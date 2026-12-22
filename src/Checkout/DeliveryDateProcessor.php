<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Checkout;

use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\CartProcessorInterface;
use Shopware\Core\Checkout\Cart\Delivery\DeliveryProcessor;
use Shopware\Core\Checkout\Cart\Delivery\Struct\Delivery;
use Shopware\Core\Checkout\Cart\Delivery\Struct\DeliveryCollection;
use Shopware\Core\Checkout\Cart\Delivery\Struct\DeliveryDate;
use Shopware\Core\Checkout\Cart\Delivery\Struct\DeliveryPosition;
use Shopware\Core\Checkout\Cart\Delivery\Struct\DeliveryPositionCollection;
use Shopware\Core\Checkout\Cart\Delivery\Struct\DeliveryTime;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\Defaults;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Webse\DeliveryTime\Calculation\DeliveryEstimate;
use Webse\DeliveryTime\Calculation\DeliveryInput;
use Webse\DeliveryTime\Calculation\DeliveryRequest;
use Webse\DeliveryTime\Service\DeliveryTimeService;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Läuft nach dem DeliveryProcessor (-5000) und vor dem PromotionDeliveryProcessor (-5100) und setzt
 * die Liefertermine der fertigen Lieferungen neu: Bearbeitungszeit (Shopware-Lieferzeit des Produkts)
 * in Versandtagen, Urlaub, Feiertage und Annahmeschluss, dazu die Transportzeit je Land und Versandart.
 * Positionen, für die das Plugin nicht rechnen kann, behalten den Termin von Shopware.
 * Delivery und DeliveryPosition haben keinen Setter für das Datum, daher werden sie neu aufgebaut.
 */
class DeliveryDateProcessor implements CartProcessorInterface
{
    public const EXTENSION = 'webseDeliveryWish';

    public function __construct(private readonly DeliveryTimeService $service)
    {
    }

    public function process(CartDataCollection $data, Cart $original, Cart $toCalculate, SalesChannelContext $context, CartBehavior $behavior): void
    {
        if ($behavior->hasPermission(DeliveryProcessor::SKIP_DELIVERY_PRICE_RECALCULATION)) {
            return;
        }

        $deliveries = $toCalculate->getDeliveries();
        if ($deliveries->count() === 0) {
            return;
        }

        $rebuilt = new DeliveryCollection();
        foreach ($deliveries as $delivery) {
            $rebuilt->add($this->rebuild($delivery, $context));
        }

        $toCalculate->setDeliveries($rebuilt);
    }

    private function rebuild(Delivery $delivery, SalesChannelContext $context): Delivery
    {
        $method = $delivery->getShippingMethod();
        $location = $delivery->getLocation();
        $countryId = $location->getCountry()->getId();
        $stateId = $location->getState()?->getId();

        $positions = new DeliveryPositionCollection();
        $changed = false;
        $shippingFrom = null;
        foreach ($delivery->getPositions() as $position) {
            $estimate = $this->positionEstimate($position, $method, $countryId, $stateId, $context);
            if ($estimate === null) {
                $positions->add($position);

                continue;
            }
            $changed = true;
            if ($shippingFrom === null || $estimate->shippingLatest > $shippingFrom) {
                $shippingFrom = $estimate->shippingLatest;
            }
            $date = new DeliveryDate($estimate->deliveryEarliest, $estimate->deliveryLatest);
            $positions->add(new DeliveryPosition(
                $position->getIdentifier(),
                $position->getLineItem(),
                $position->getQuantity(),
                $position->getPrice(),
                $date,
            ));
        }

        if (!$changed) {
            return $delivery;
        }

        $new = new Delivery(
            $positions,
            $this->latestDate($positions, $delivery->getDeliveryDate()),
            $method,
            $location,
            $delivery->getShippingCosts(),
        );
        $new->setRuleIds($delivery->getRuleIds());
        foreach ($delivery->getExtensions() as $name => $extension) {
            $new->addExtension($name, $extension);
        }
        // Grundlage für den Wunschtermin: spätester Versandtag aller Positionen, die das Plugin rechnet.
        $new->addArrayExtension(self::EXTENSION, [
            'shippingFrom' => $shippingFrom?->format('Y-m-d'),
            'useShippingMethodTime' => ($method->getCustomFields()[WebseDeliveryTime::FIELD_SHIPPING_USE_SHOPWARE] ?? false) === true,
        ]);

        return $new;
    }

    private function positionEstimate(DeliveryPosition $position, ShippingMethodEntity $method, string $countryId, ?string $stateId, SalesChannelContext $context): ?DeliveryEstimate
    {
        $item = $position->getLineItem();
        $information = $item->getDeliveryInformation();

        $customFields = $item->getPayloadValue('customFields');
        if (\is_array($customFields) && !empty($customFields[WebseDeliveryTime::FIELD_CUSTOM_ACTIVE])) {
            // Individuelle Lieferzeit (Freitext): kein berechenbarer Termin.
            return null;
        }

        $productTime = $information?->getDeliveryTime();
        $restockDays = null;
        if ($information !== null && $information->getStock() < $position->getQuantity()) {
            $restock = $information->getRestockTime();
            if ($restock !== null && $restock > 0) {
                $restockDays = $restock;
            }
        }

        $methodTime = $method->getDeliveryTime() !== null ? DeliveryTime::createFromEntity($method->getDeliveryTime()) : null;
        $useShopware = ($method->getCustomFields()[WebseDeliveryTime::FIELD_SHIPPING_USE_SHOPWARE] ?? false) === true;

        $input = new DeliveryInput(
            $method->getId(),
            $countryId,
            $stateId,
            $this->time($productTime),
            $this->time($methodTime),
            $useShopware,
            $restockDays,
            $this->releaseDate($item),
            DeliveryInput::manufacturingFrom(\is_array($customFields) ? $customFields : []),
        );

        return $this->service->estimate($context->getSalesChannelId(), $input);
    }

    /**
     * @return ?array{0: int, 1: int, 2: string}
     */
    private function time(?DeliveryTime $time): ?array
    {
        if ($time === null) {
            return null;
        }

        return [$time->getMin(), $time->getMax(), $time->getUnit() ?: DeliveryRequest::UNIT_DAY];
    }

    private function releaseDate(LineItem $item): ?\DateTimeImmutable
    {
        $value = $item->getPayloadValue('releaseDate');
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat(Defaults::STORAGE_DATE_TIME_FORMAT, $value)
            ?: \DateTimeImmutable::createFromFormat(\DATE_ATOM, $value);
        if ($date === false || $date <= new \DateTimeImmutable()) {
            return null;
        }

        return $date;
    }

    /**
     * Wie Shopware: Die Lieferung kommt, wenn die späteste Position kommt.
     */
    private function latestDate(DeliveryPositionCollection $positions, DeliveryDate $fallback): DeliveryDate
    {
        $earliest = null;
        $latest = null;
        foreach ($positions as $position) {
            $date = $position->getDeliveryDate();
            if ($earliest === null || $date->getEarliest() > $earliest) {
                $earliest = $date->getEarliest();
            }
            if ($latest === null || $date->getLatest() > $latest) {
                $latest = $date->getLatest();
            }
        }

        if ($earliest === null || $latest === null) {
            return $fallback;
        }

        return new DeliveryDate($earliest, $latest);
    }
}
