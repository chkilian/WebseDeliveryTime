<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryDefinition;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Webse\DeliveryTime\Calculation\DeliveryInput;
use Webse\DeliveryTime\Service\DeliveryTimeService;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Lieferstatus „In Fertigung“: Bei Bestellungen mit Produkten in Fertigung merkt sich die Lieferung den
 * geplanten Versand (Zusatzfelder) und geht – im Ablauf „Automatisch“ – gleich auf „In Fertigung“. Am
 * geplanten Fertigungsende geht sie zurück auf „Offen“ und läuft dann in den normalen Versand.
 * Im Ablauf „Per Klick“ setzt der Händler beides selbst in der Bestellung.
 */
class ProductionService
{
    public function __construct(
        private readonly DeliveryTimeService $deliveryTime,
        private readonly SystemConfigService $config,
        private readonly StateMachineRegistry $stateMachineRegistry,
        private readonly EntityRepository $deliveryRepository,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function mode(?string $salesChannelId): string
    {
        return $this->config->get(WebseDeliveryTime::CONFIG_DOMAIN . 'productionMode', $salesChannelId) === ProductionState::MODE_MANUAL
            ? ProductionState::MODE_MANUAL
            : ProductionState::MODE_AUTO;
    }

    /**
     * Nach dem Bestellabschluss: geplanten Versand an der Lieferung speichern und im Ablauf „Automatisch“
     * auf „In Fertigung“ setzen. Fehler hier dürfen die Bestellung nicht stören.
     */
    public function onOrderPlaced(OrderEntity $order, string $salesChannelId, Context $context): void
    {
        try {
            $manufacturing = [];
            foreach ($order->getLineItems() ?? [] as $lineItem) {
                if ($lineItem->getType() !== 'product') {
                    continue;
                }
                $customFields = $lineItem->getPayload()['customFields'] ?? [];
                $times = DeliveryInput::manufacturingFrom(\is_array($customFields) ? $customFields : []);
                if ($times !== null) {
                    $manufacturing[] = $times;
                }
            }
            if ($manufacturing === []) {
                return;
            }

            $delivery = $order->getDeliveries()?->first();
            if ($delivery === null) {
                return;
            }

            $address = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(`country_id`)) AS `country`, LOWER(HEX(`country_state_id`)) AS `state`
                   FROM `order_address` WHERE `id` = :id AND `version_id` = :version',
                ['id' => Uuid::fromHexToBytes($delivery->getShippingOrderAddressId()), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ) ?: [];

            $shipFrom = null;
            $productionEnd = null;
            foreach ($manufacturing as $times) {
                $estimate = $this->deliveryTime->estimate($salesChannelId, new DeliveryInput(
                    $delivery->getShippingMethodId(),
                    $address['country'] ?? null,
                    $address['state'] ?? null,
                    null,
                    null,
                    false,
                    null,
                    null,
                    $times,
                ), \DateTimeImmutable::createFromInterface($order->getOrderDateTime()));
                if ($estimate === null) {
                    continue;
                }
                $shipFrom = max($shipFrom ?? '', $estimate->shippingEarliest->format('Y-m-d'));
                $productionEnd = max($productionEnd ?? '', $estimate->shippingLatest->format('Y-m-d'));
            }

            if ($productionEnd !== null) {
                $this->deliveryRepository->update([[
                    'id' => $delivery->getId(),
                    'customFields' => array_merge($delivery->getCustomFields() ?? [], [
                        ProductionState::FIELD_SHIP_FROM => $shipFrom,
                        ProductionState::FIELD_PRODUCTION_END => $productionEnd,
                    ]),
                ]], $context);
            }

            if ($this->mode($salesChannelId) === ProductionState::MODE_AUTO) {
                $this->transition($delivery->getId(), ProductionState::ACTION_START, $context);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('WebseDeliveryTime: Status „In Fertigung“ nicht gesetzt: ' . $exception->getMessage(), ['orderId' => $order->getId()]);
        }
    }

    /**
     * Ablauf „Automatisch“: Lieferungen „In Fertigung“, deren geplantes Fertigungsende erreicht ist, zurück auf „Offen“.
     *
     * @return int Anzahl umgestellter Lieferungen
     */
    public function finishDue(Context $context): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`delivery`.`id`)) AS `id`,
                    LOWER(HEX(`o`.`sales_channel_id`)) AS `salesChannelId`,
                    JSON_UNQUOTE(JSON_EXTRACT(`delivery`.`custom_fields`, :path)) AS `productionEnd`
               FROM `order_delivery` AS `delivery`
               JOIN `order` AS `o` ON `o`.`id` = `delivery`.`order_id` AND `o`.`version_id` = `delivery`.`order_version_id`
               JOIN `state_machine_state` AS `state` ON `state`.`id` = `delivery`.`state_id`
              WHERE `state`.`technical_name` = :state
                AND `delivery`.`version_id` = :version',
            [
                'path' => '$.' . ProductionState::FIELD_PRODUCTION_END,
                'state' => ProductionState::STATE,
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            ],
        );

        $count = 0;
        foreach ($rows as $row) {
            $salesChannelId = (string) $row['salesChannelId'];
            $end = $row['productionEnd'] ?? null;
            if (!\is_string($end) || $end === '' || $end === 'null' || $this->mode($salesChannelId) !== ProductionState::MODE_AUTO) {
                continue;
            }
            $timezone = $this->deliveryTime->settings($salesChannelId)['timezone'];
            if ($end > (new \DateTimeImmutable('now', $timezone))->format('Y-m-d')) {
                continue;
            }
            try {
                $this->transition((string) $row['id'], ProductionState::ACTION_DONE, $context);
                ++$count;
            } catch (\Throwable $exception) {
                $this->logger->error('WebseDeliveryTime: Fertigung nicht abgeschlossen: ' . $exception->getMessage(), ['deliveryId' => $row['id']]);
            }
        }

        return $count;
    }

    private function transition(string $deliveryId, string $action, Context $context): void
    {
        $this->stateMachineRegistry->transition(
            new Transition(OrderDeliveryDefinition::ENTITY_NAME, $deliveryId, $action, 'stateId'),
            $context,
        );
    }
}
