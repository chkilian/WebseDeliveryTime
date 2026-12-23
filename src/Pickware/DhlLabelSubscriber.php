<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Pickware;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Webse\DeliveryTime\Checkout\WishDateService;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Pickware DHL, Fenster „Versandetikett erstellen“: Hat die Bestellung einen Wunschtermin des Plugins und
 * noch keinen DHL-Wunschtag, wird der Wunschtermin als Wunschtag vorbelegt. Er bleibt im Fenster änderbar
 * und lässt sich dort leeren. DHL berechnet den Wunschtag als Zusatzleistung.
 *
 * Ohne Pickware kommt das Event nie, die Klassen von Pickware werden deshalb nicht importiert.
 */
class DhlLabelSubscriber implements EventSubscriberInterface
{
    /** Pickware\ShippingBundle\Shipment\ShipmentBlueprintCreatedEvent::EVENT_NAME */
    public const EVENT = 'pickware_shipping.shipment.blueprint_created';
    public const CONFIG_KEY = 'wishDateDhlLabel';

    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $config,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Nach Pickware (Priorität 0), das einen DHL-Wunschtag aus dem Checkout überträgt.
        return [self::EVENT => ['onBlueprintCreated', -100]];
    }

    public function onBlueprintCreated(object $event): void
    {
        try {
            if (!method_exists($event, 'getShipmentBlueprint') || !method_exists($event, 'getOrderId')) {
                return;
            }
            $blueprint = $event->getShipmentBlueprint();
            if (!method_exists($blueprint, 'getShipmentConfig') || !method_exists($blueprint, 'setShipmentConfig')) {
                return;
            }
            if (method_exists($blueprint, 'getCarrierTechnicalName')
                && strtolower((string) $blueprint->getCarrierTechnicalName()) !== 'dhl') {
                return;
            }
            $shipmentConfig = $blueprint->getShipmentConfig();
            if (!\is_array($shipmentConfig) || !empty($shipmentConfig['preferredDay'])) {
                return;
            }

            $row = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`, `custom_fields` FROM `order`
                  WHERE `id` = :id AND `version_id` = :version',
                [
                    'id' => Uuid::fromHexToBytes((string) $event->getOrderId()),
                    'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                ],
            );
            if ($row === false) {
                return;
            }
            // Standard an, auch wenn die Einstellung noch nie gespeichert wurde.
            $enabled = $this->config->get(WebseDeliveryTime::CONFIG_DOMAIN . self::CONFIG_KEY, $row['sales_channel_id']);
            if ($enabled !== null && !filter_var($enabled, \FILTER_VALIDATE_BOOL)) {
                return;
            }

            $customFields = json_decode((string) ($row['custom_fields'] ?? ''), true);
            $wish = \is_array($customFields) ? substr((string) ($customFields[WebseDeliveryTime::FIELD_WISH_DATE] ?? ''), 0, 10) : '';
            // Pickware lässt im Fenster keine vergangenen Tage zu.
            if (!WishDateService::isDate($wish) || $wish < (new \DateTimeImmutable('today'))->format('Y-m-d')) {
                return;
            }

            $shipmentConfig['preferredDay'] = $wish;
            $blueprint->setShipmentConfig($shipmentConfig);
        } catch (\Throwable) {
            // Die Vorbelegung ist eine Hilfe, das Etikett-Fenster darf daran nicht scheitern.
        }
    }
}
