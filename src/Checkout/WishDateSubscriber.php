<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Checkout;

use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Cart\Order\CartConvertedEvent;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Defaults;
use Shopware\Storefront\Event\StorefrontRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Wunschtermin in die Bestellung schreiben (Zusatzfeld webse_delivery_date, dasselbe Feld wie im
 * CheckoutEnhancer, und als voraussichtliche Zustellung der Lieferung) und den Wunschtag von Pickware DHL auf mögliche Tage begrenzen:
 * - im Formular „DHL Wunschpaket“ fallen Tage weg, an denen wir nicht liefern können (zu früh, Urlaub,
 *   Feiertage, Annahmeschluss); das Pickware-Template hat keine Blöcke, daher über StorefrontRenderEvent;
 * - beim Bestellen wird ein trotzdem gesetzter, unmöglicher Pickware-Wunschtag wieder entfernt.
 */
class WishDateSubscriber implements EventSubscriberInterface
{
    public const PICKWARE_VIEW = '@Storefront/storefront/pickware-dhl/preferred-delivery-form/preferred-delivery-form.html.twig';
    public const PICKWARE_FIELD = 'pickware_dhl_preferred_day';

    /** Ursprünglich berechnete Zustellung (Y-m-d) an der Lieferung, die Administration zeigt sie durchgestrichen. */
    public const FIELD_ORIGINAL_EARLIEST = 'webse_delivery_original_earliest';
    public const FIELD_ORIGINAL_LATEST = 'webse_delivery_original_latest';

    /** Pickware prüft die Tage bis weit in die Zukunft, wir rechnen dafür entsprechend viele Tage. */
    private const PICKWARE_HORIZON = 60;

    public function __construct(
        private readonly WishDateService $wishDates,
        private readonly CartService $cartService,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Nach Pickware (schreibt den DHL-Wunschtag) und nach dem CheckoutEnhancer (eigenes Feld).
            CartConvertedEvent::class => ['onCartConverted', -1000],
            CheckoutOrderPlacedEvent::class => 'onOrderPlaced',
            StorefrontRenderEvent::class => ['onRender', -100],
        ];
    }

    public function onCartConverted(CartConvertedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $cart = $event->getCart();
        $converted = $event->getConvertedCart();
        $customFields = \is_array($converted['customFields'] ?? null) ? $converted['customFields'] : [];
        $changed = false;

        $wish = $this->wishDates->resolve($cart, $context);
        if ($wish !== null) {
            $customFields[WebseDeliveryTime::FIELD_WISH_DATE] = $wish;
            $changed = true;
            $converted = $this->deliverOnWishDate($converted, $wish);
        }

        $pickware = $customFields[self::PICKWARE_FIELD] ?? null;
        if (\is_string($pickware) && $pickware !== '') {
            $allowed = $this->allowedDays($cart, $context);
            if ($allowed !== null && !isset($allowed[substr($pickware, 0, 10)])) {
                unset($customFields[self::PICKWARE_FIELD]);
                $changed = true;
            } elseif ($wish === null && WishDateService::isDate(substr($pickware, 0, 10))) {
                // DHL-Wunschtag von Pickware: wie der eigene Wunschtermin die voraussichtliche Zustellung.
                $converted = $this->deliverOnWishDate($converted, substr($pickware, 0, 10));
                $changed = true;
            }
        }

        if ($changed) {
            $converted['customFields'] = $customFields;
            $event->setConvertedCart($converted);
        }
    }

    /**
     * Mit Wunschtermin ist der Wunschtermin die voraussichtliche Zustellung der Lieferung: So nennen
     * Bestellung, Mails und Dokumente denselben Tag. Der Wunschtermin liegt nie vor dem berechneten Termin.
     *
     * @param array<string, mixed> $converted
     *
     * @return array<string, mixed>
     */
    private function deliverOnWishDate(array $converted, string $wish): array
    {
        if (!\is_array($converted['deliveries'] ?? null)) {
            return $converted;
        }
        $date = (new \DateTimeImmutable($wish))->setTime(0, 0)->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach ($converted['deliveries'] as $key => $delivery) {
            if (!\is_array($delivery)) {
                continue;
            }
            $deliveryFields = \is_array($delivery['customFields'] ?? null) ? $delivery['customFields'] : [];
            $deliveryFields[self::FIELD_ORIGINAL_EARLIEST] = substr((string) ($delivery['shippingDateEarliest'] ?? ''), 0, 10) ?: null;
            $deliveryFields[self::FIELD_ORIGINAL_LATEST] = substr((string) ($delivery['shippingDateLatest'] ?? ''), 0, 10) ?: null;
            $delivery['customFields'] = $deliveryFields;
            $delivery['shippingDateEarliest'] = $date;
            $delivery['shippingDateLatest'] = $date;
            $converted['deliveries'][$key] = $delivery;
        }

        return $converted;
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $this->wishDates->store(null);
    }

    public function onRender(StorefrontRenderEvent $event): void
    {
        if ($event->getView() !== self::PICKWARE_VIEW) {
            return;
        }
        $parameters = $event->getParameters();
        $services = $parameters['availableServices'] ?? null;
        if (!\is_array($services) || !\is_array($services['preferredDay']['validDays'] ?? null)) {
            return;
        }

        $context = $event->getSalesChannelContext();
        $cart = $this->cartService->getCart($context->getToken(), $context);
        $allowed = $this->allowedDays($cart, $context);
        if ($allowed === null) {
            return;
        }

        $services['preferredDay']['validDays'] = array_values(array_filter(
            $services['preferredDay']['validDays'],
            static function ($day) use ($allowed): bool {
                $start = \is_array($day) ? ($day['start'] ?? null) : null;
                if (!\is_string($start) || $start === '') {
                    return true;
                }
                try {
                    // Wie das Pickware-Template (|date('Y-m-d')): in der Standard-Zeitzone von PHP/Twig.
                    $date = (new \DateTimeImmutable($start))
                        ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
                        ->format('Y-m-d');
                } catch (\Exception) {
                    return true;
                }

                return isset($allowed[$date]);
            },
        ));
        $event->setParameter('availableServices', $services);
    }

    /**
     * Mögliche Zustelltage als Schlüssel. null, wenn das Plugin für diesen Warenkorb nicht rechnen kann,
     * dann bleibt Pickware unverändert.
     *
     * @return ?array<string, true>
     */
    private function allowedDays(\Shopware\Core\Checkout\Cart\Cart $cart, \Shopware\Core\System\SalesChannel\SalesChannelContext $context): ?array
    {
        $dates = $this->wishDates->dates($cart, $context, self::PICKWARE_HORIZON);
        if ($dates === []) {
            return null;
        }
        $allowed = [];
        foreach ($dates as $date) {
            $allowed[$date->format('Y-m-d')] = true;
        }

        return $allowed;
    }
}
