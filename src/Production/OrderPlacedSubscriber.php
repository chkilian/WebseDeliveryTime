<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class OrderPlacedSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly ProductionService $production)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // Nach den Shopware-Abläufen (Bestellbestätigung), damit die Mail „In Fertigung“ danach kommt.
        return [CheckoutOrderPlacedEvent::class => ['onOrderPlaced', -100]];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $this->production->onOrderPlaced($event->getOrder(), $event->getSalesChannelId(), $event->getContext());
    }
}
