<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Storefront;

use Shopware\Core\Checkout\Cart\Delivery\Struct\DeliveryTime;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Webse\DeliveryTime\Calculation\DeliveryInput;
use Webse\DeliveryTime\Calculation\DeliveryRequest;
use Webse\DeliveryTime\Service\DeliveryTimeService;
use Webse\DeliveryTime\Service\OccasionService;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Produktseite: derselbe Lieferzeitraum wie im Warenkorb (Versandart und Lieferland aus dem Kontext,
 * Menge = Mindestabnahme), angezeigt in Werktagen ab heute (Christian 19.12.2026: Tage statt Datum).
 * Hängt als Erweiterung „webseDeliveryEstimate“ am Produkt.
 */
class ProductPageSubscriber implements EventSubscriberInterface
{
    public const EXTENSION = 'webseDeliveryEstimate';

    public function __construct(
        private readonly DeliveryTimeService $service,
        private readonly SystemConfigService $config,
        private readonly OccasionService $occasions,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ProductPageLoadedEvent::class => 'onProductPageLoaded'];
    }

    public function onProductPageLoaded(ProductPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        if ($this->config->get(WebseDeliveryTime::CONFIG_DOMAIN . 'showProductPage', $context->getSalesChannelId()) === false) {
            return;
        }

        $product = $event->getPage()->getProduct();
        $estimate = $this->estimate($product, $context);
        if ($estimate !== null) {
            $product->addExtension(self::EXTENSION, new ArrayStruct($estimate));
        }
    }

    /**
     * @return ?array<string, mixed>
     */
    public function estimate(SalesChannelProductEntity $product, SalesChannelContext $context): ?array
    {
        $customFields = $product->getTranslation('customFields') ?? $product->getCustomFields() ?? [];
        if (\is_array($customFields) && !empty($customFields[WebseDeliveryTime::FIELD_CUSTOM_ACTIVE])) {
            return null;
        }

        $method = $context->getShippingMethod();
        $location = $context->getShippingLocation();

        $manufacturing = DeliveryInput::manufacturingFrom(\is_array($customFields) ? $customFields : []);
        $quantity = max(1, (int) $product->getMinPurchase());
        $restockDays = null;
        if ((int) $product->getAvailableStock() < $quantity && (int) $product->getRestockTime() > 0) {
            $restockDays = (int) $product->getRestockTime();
        }

        $releaseDate = $product->getReleaseDate();
        $release = $releaseDate !== null && $releaseDate > new \DateTimeImmutable()
            ? \DateTimeImmutable::createFromInterface($releaseDate)
            : null;

        $productTime = $product->getDeliveryTime() !== null ? DeliveryTime::createFromEntity($product->getDeliveryTime()) : null;
        $methodTime = $method->getDeliveryTime() !== null ? DeliveryTime::createFromEntity($method->getDeliveryTime()) : null;

        $estimate = $this->service->estimate($context->getSalesChannelId(), new DeliveryInput(
            $method->getId(),
            $location->getCountry()->getId(),
            $location->getState()?->getId(),
            $productTime !== null ? [$productTime->getMin(), $productTime->getMax(), $productTime->getUnit() ?: DeliveryRequest::UNIT_DAY] : null,
            $methodTime !== null ? [$methodTime->getMin(), $methodTime->getMax(), $methodTime->getUnit() ?: DeliveryRequest::UNIT_DAY] : null,
            ($method->getCustomFields()[WebseDeliveryTime::FIELD_SHIPPING_USE_SHOPWARE] ?? false) === true,
            $restockDays,
            $release,
            $manufacturing,
        ));

        if ($estimate === null) {
            return null;
        }

        $countryId = $location->getCountry()->getId();
        $stateId = $location->getState()?->getId();
        $salesChannelId = $context->getSalesChannelId();

        $deadline = $this->service->orderDeadline($salesChannelId, $estimate);
        $timezone = $this->service->settings($salesChannelId)['timezone'];
        $today = (new \DateTimeImmutable('now', $timezone))->format('Y-m-d');
        $deadlineDate = $deadline?->format('Y-m-d');

        return [
            'deadline' => $deadline?->format(\DATE_ATOM),
            'deadlineTime' => $deadline?->format('H:i'),
            'deadlineDate' => $deadlineDate,
            'deadlineDay' => match (true) {
                $deadlineDate === null => null,
                $deadlineDate === $today => 'today',
                $deadlineDate === (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d') => 'tomorrow',
                default => 'weekday',
            },
            'productId' => $product->getId(),
            'shippingFree' => $product->getShippingFree() === true,
            'daysMin' => $this->service->workdaysUntil($salesChannelId, $countryId, $stateId, $estimate->deliveryEarliest),
            'daysMax' => $this->service->workdaysUntil($salesChannelId, $countryId, $stateId, $estimate->deliveryLatest),
            'earliest' => $estimate->deliveryEarliest->format('Y-m-d'),
            'latest' => $estimate->deliveryLatest->format('Y-m-d'),
            'sameDay' => $estimate->deliveryEarliest->format('Y-m-d') === $estimate->deliveryLatest->format('Y-m-d'),
            'cutoff' => $estimate->cutoff?->format(\DATE_ATOM),
            'restock' => $restockDays !== null && $manufacturing === null,
            'manufacturing' => $manufacturing !== null,
            'vacation' => $this->service->affectedByVacation($salesChannelId, $estimate),
            // „Kommt 4 Tage vor Weihnachten an“: nächster Anlass nach dem spätesten Liefertag
            'occasion' => $this->occasions->next($salesChannelId, $estimate->deliveryLatest),
        ];
    }
}
