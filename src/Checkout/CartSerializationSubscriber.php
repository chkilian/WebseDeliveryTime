<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Checkout;

use Shopware\Core\Checkout\Cart\Event\CartBeforeSerializationEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Shopware entfernt Zusatzfelder aus dem Payload der Warenkorb-Positionen, wenn sie nicht freigegeben
 * sind. Der Liefertermin-Prozessor braucht „Individuelle Lieferzeit“ an der Position.
 */
class CartSerializationSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [CartBeforeSerializationEvent::class => 'allowCustomFields'];
    }

    public function allowCustomFields(CartBeforeSerializationEvent $event): void
    {
        $event->addCustomFieldToAllowList(WebseDeliveryTime::FIELD_CUSTOM_ACTIVE);
        $event->addCustomFieldToAllowList(WebseDeliveryTime::FIELD_CUSTOM_TEXT);
        $event->addCustomFieldToAllowList(WebseDeliveryTime::FIELD_MANUFACTURING);
        $event->addCustomFieldToAllowList(WebseDeliveryTime::FIELD_MANUFACTURING_MIN);
        $event->addCustomFieldToAllowList(WebseDeliveryTime::FIELD_MANUFACTURING_MAX);
    }
}
