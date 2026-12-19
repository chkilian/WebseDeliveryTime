<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Order\OrderStates;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Webse\DeliveryTime\Calculation\DeliveryInput;
use Webse\DeliveryTime\Service\DeliveryTimeService;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Bestellstatus „In Fertigung“: Bei Bestellungen mit Produkten in Fertigung merkt sich die Lieferung den
 * geplanten Versand (Zusatzfelder). Im Ablauf „Automatisch“ geht die Bestellung mit dem Zahlungseingang auf
 * „In Fertigung“ und am geplanten Fertigungsende (oder beim Versand) auf „In Bearbeitung“. Der Lieferstatus
 * bleibt die ganze Zeit „Offen“ und geht beim Versand wie gewohnt auf (teilweise) versendet.
 * Im Ablauf „Per Klick“ setzt der Händler den Bestellstatus selbst.
 */
class ProductionService
{
    public function __construct(
        private readonly DeliveryTimeService $deliveryTime,
        private readonly SystemConfigService $config,
        private readonly StateMachineRegistry $stateMachineRegistry,
        private readonly EntityRepository $deliveryRepository,
        private readonly EntityRepository $orderRepository,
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
     * Nach dem Bestellabschluss: geplanten Versand an der Lieferung speichern. Im Ablauf „Automatisch“ geht
     * die Lieferung erst mit dem Zahlungseingang auf „In Fertigung“ (Christian 19.12.2026), außer die
     * Zahlung ist schon da. Fehler hier dürfen die Bestellung nicht stören.
     */
    public function onOrderPlaced(OrderEntity $order, string $salesChannelId, Context $context): void
    {
        try {
            $planned = $this->plan($order, $salesChannelId, \DateTimeImmutable::createFromInterface($order->getOrderDateTime()), $context, false);
            if ($planned && $this->mode($salesChannelId) === ProductionState::MODE_AUTO && $this->isPaid($order->getId())) {
                $this->transition($order->getId(), ProductionState::ACTION_START, $context);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('WebseDeliveryTime: Fertigung nicht geplant: ' . $exception->getMessage(), ['orderId' => $order->getId()]);
        }
    }

    /**
     * Zahlungseingang (Zahlung „Bezahlt“): Im Ablauf „Automatisch“ beginnt jetzt die Fertigung. Der geplante
     * Versand und die Zustellung werden ab heute neu gerechnet, dann geht die Bestellung auf „In Fertigung“
     * (Kundenmail per Flow). Nur Bestellungen „Offen“ oder „In Bearbeitung“ mit offener Lieferung.
     */
    public function onPaid(string $transactionId, Context $context): void
    {
        try {
            $orderId = $this->connection->fetchOne(
                'SELECT LOWER(HEX(`order_id`)) FROM `order_transaction` WHERE `id` = :id AND `version_id` = :version',
                ['id' => Uuid::fromHexToBytes($transactionId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
            if (!\is_string($orderId) || $orderId === '') {
                return;
            }

            $criteria = new Criteria([$orderId]);
            $criteria->addAssociation('lineItems');
            $criteria->addAssociation('deliveries.stateMachineState');
            $criteria->addAssociation('stateMachineState');
            $order = $this->orderRepository->search($criteria, $context)->first();
            if (!$order instanceof OrderEntity || $this->mode($order->getSalesChannelId()) !== ProductionState::MODE_AUTO) {
                return;
            }
            $orderState = $order->getStateMachineState()?->getTechnicalName();
            if (!\in_array($orderState, [OrderStates::STATE_OPEN, OrderStates::STATE_IN_PROGRESS], true)) {
                return;
            }

            if ($this->plan($order, $order->getSalesChannelId(), new \DateTimeImmutable(), $context, true)) {
                $this->transition($order->getId(), ProductionState::ACTION_START, $context);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('WebseDeliveryTime: Status „In Fertigung“ nicht gesetzt: ' . $exception->getMessage(), ['transactionId' => $transactionId]);
        }
    }

    /**
     * Rechnet für die Produkte in Fertigung den geplanten Versand ab $now und speichert ihn an der ersten
     * Lieferung (Zusatzfelder). Mit $updateDeliveryDate auch die voraussichtliche Zustellung der Lieferung.
     *
     * @return bool true, wenn die Bestellung Produkte in Fertigung hat und die Lieferung noch nicht ganz versendet ist
     */
    private function plan(OrderEntity $order, string $salesChannelId, \DateTimeImmutable $now, Context $context, bool $updateDeliveryDate): bool
    {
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
        $delivery = $order->getDeliveries()?->first();
        if ($manufacturing === [] || $delivery === null) {
            return false;
        }
        $state = $delivery->getStateMachineState()?->getTechnicalName();
        if ($state !== null && !\in_array($state, [OrderDeliveryStates::STATE_OPEN, OrderDeliveryStates::STATE_PARTIALLY_SHIPPED], true)) {
            return false;
        }

        $address = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`country_id`)) AS `country`, LOWER(HEX(`country_state_id`)) AS `state`
               FROM `order_address` WHERE `id` = :id AND `version_id` = :version',
            ['id' => Uuid::fromHexToBytes($delivery->getShippingOrderAddressId()), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ) ?: [];

        $shipFrom = $productionEnd = $deliveryFrom = $deliveryTo = null;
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
            ), $now);
            if ($estimate === null) {
                continue;
            }
            $shipFrom = max($shipFrom ?? $estimate->shippingEarliest, $estimate->shippingEarliest);
            $productionEnd = max($productionEnd ?? $estimate->shippingLatest, $estimate->shippingLatest);
            $deliveryFrom = max($deliveryFrom ?? $estimate->deliveryEarliest, $estimate->deliveryEarliest);
            $deliveryTo = max($deliveryTo ?? $estimate->deliveryLatest, $estimate->deliveryLatest);
        }

        if ($shipFrom !== null && $productionEnd !== null) {
            $update = [
                'id' => $delivery->getId(),
                'customFields' => array_merge($delivery->getCustomFields() ?? [], [
                    ProductionState::FIELD_SHIP_FROM => $shipFrom->format('Y-m-d'),
                    ProductionState::FIELD_PRODUCTION_END => $productionEnd->format('Y-m-d'),
                ]),
            ];
            // Zustellung nur nach hinten schieben: andere Artikel der Lieferung können länger brauchen.
            if ($updateDeliveryDate && $deliveryFrom !== null && $deliveryTo !== null) {
                $update['shippingDateEarliest'] = max($deliveryFrom, \DateTimeImmutable::createFromInterface($delivery->getShippingDateEarliest()));
                $update['shippingDateLatest'] = max($deliveryTo, \DateTimeImmutable::createFromInterface($delivery->getShippingDateLatest()));
            }
            $this->deliveryRepository->update([$update], $context);
        }

        return true;
    }

    private function isPaid(string $orderId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM `order_transaction` AS `transaction`
               JOIN `state_machine_state` AS `state` ON `state`.`id` = `transaction`.`state_id`
              WHERE `transaction`.`order_id` = :id AND `transaction`.`version_id` = :version
                AND `state`.`technical_name` = :paid
              LIMIT 1',
            [
                'id' => Uuid::fromHexToBytes($orderId),
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'paid' => OrderTransactionStates::STATE_PAID,
            ],
        );
    }

    /**
     * Ablauf „Automatisch“: Bestellungen „In Fertigung“, deren geplantes Fertigungsende erreicht ist, auf
     * „In Bearbeitung“.
     *
     * @return int Anzahl umgestellter Bestellungen
     */
    public function finishDue(Context $context): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`o`.`id`)) AS `id`,
                    LOWER(HEX(`o`.`sales_channel_id`)) AS `salesChannelId`,
                    MAX(JSON_UNQUOTE(JSON_EXTRACT(`delivery`.`custom_fields`, :path))) AS `productionEnd`
               FROM `order` AS `o`
               JOIN `state_machine_state` AS `state` ON `state`.`id` = `o`.`state_id`
               JOIN `order_delivery` AS `delivery` ON `delivery`.`order_id` = `o`.`id` AND `delivery`.`order_version_id` = `o`.`version_id`
              WHERE `state`.`technical_name` = :state
                AND `o`.`version_id` = :version
              GROUP BY `o`.`id`, `o`.`sales_channel_id`',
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
                $this->logger->error('WebseDeliveryTime: Fertigung nicht abgeschlossen: ' . $exception->getMessage(), ['orderId' => $row['id']]);
            }
        }

        return $count;
    }

    /**
     * Ablauf „Automatisch“: Geht die Lieferung ganz auf „Versendet“, während die Bestellung „In Fertigung“ ist,
     * ist die Fertigung vorbei: Bestellung auf „In Bearbeitung“. „Teilweise versendet“ (gemischter Warenkorb)
     * ändert den Bestellstatus nicht.
     */
    public function onDeliveryShipped(string $deliveryId, Context $context): void
    {
        try {
            $row = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(`o`.`id`)) AS `id`, LOWER(HEX(`o`.`sales_channel_id`)) AS `salesChannelId`
                   FROM `order_delivery` AS `delivery`
                   JOIN `order` AS `o` ON `o`.`id` = `delivery`.`order_id` AND `o`.`version_id` = `delivery`.`order_version_id`
                   JOIN `state_machine_state` AS `state` ON `state`.`id` = `o`.`state_id`
                  WHERE `delivery`.`id` = :id AND `delivery`.`version_id` = :version AND `state`.`technical_name` = :state',
                [
                    'id' => Uuid::fromHexToBytes($deliveryId),
                    'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                    'state' => ProductionState::STATE,
                ],
            );
            if ($row === false || $this->mode((string) $row['salesChannelId']) !== ProductionState::MODE_AUTO) {
                return;
            }
            $this->transition((string) $row['id'], ProductionState::ACTION_DONE, $context);
        } catch (\Throwable $exception) {
            $this->logger->error('WebseDeliveryTime: Fertigung beim Versand nicht abgeschlossen: ' . $exception->getMessage(), ['deliveryId' => $deliveryId]);
        }
    }

    private function transition(string $orderId, string $action, Context $context): void
    {
        $this->stateMachineRegistry->transition(
            new Transition(OrderDefinition::ENTITY_NAME, $orderId, $action, 'stateId'),
            $context,
        );
    }
}
