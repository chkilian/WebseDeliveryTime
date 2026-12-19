<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\System\StateMachine\Event\StateMachineStateChangeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Bestellabschluss: geplanten Versand speichern. Zahlungseingang: im Ablauf „Automatisch“ Bestellung auf
 * „In Fertigung“. Lieferung ganz versendet: Fertigung vorbei, Bestellung auf „In Bearbeitung“.
 */
class OrderPlacedSubscriber implements EventSubscriberInterface
{
    public const PAID_EVENT = 'state_enter.order_transaction.state.paid';
    public const SHIPPED_EVENT = 'state_enter.order_delivery.state.shipped';

    public function __construct(private readonly ProductionService $production)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Nach den Shopware-Abläufen (Bestellbestätigung).
            CheckoutOrderPlacedEvent::class => ['onOrderPlaced', -100],
            self::PAID_EVENT => ['onPaid', -100],
            self::SHIPPED_EVENT => ['onShipped', -100],
        ];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $this->production->onOrderPlaced($event->getOrder(), $event->getSalesChannelId(), $event->getContext());
    }

    public function onPaid(StateMachineStateChangeEvent $event): void
    {
        if ($event->getTransitionSide() !== StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_ENTER) {
            return;
        }
        $this->production->onPaid($event->getTransition()->getEntityId(), $event->getContext());
    }

    public function onShipped(StateMachineStateChangeEvent $event): void
    {
        if ($event->getTransitionSide() !== StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_ENTER) {
            return;
        }
        $this->production->onDeliveryShipped($event->getTransition()->getEntityId(), $event->getContext());
    }
}
