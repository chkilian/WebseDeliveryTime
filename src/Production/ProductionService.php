<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Checkout\Order\OrderEntity;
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
 * Lieferstatus „In Fertigung“: Bei Bestellungen mit Produkten in Fertigung merkt sich die Lieferung den
 * geplanten Versand (Zusatzfelder) und geht – im Ablauf „Automatisch“ – mit dem Zahlungseingang auf „In Fertigung“. Am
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
            $delivery = $this->plan($order, $salesChannelId, \DateTimeImmutable::createFromInterface($order->getOrderDateTime()), $context, false);
            if ($delivery !== null && $this->mode($salesChannelId) === ProductionState::MODE_AUTO && $this->isPaid($order->getId())) {
                $this->transition($delivery, ProductionState::ACTION_START, $context);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('WebseDeliveryTime: Fertigung nicht geplant: ' . $exception->getMessage(), ['orderId' => $order->getId()]);
        }
    }

    /**
     * Zahlungseingang (Zahlung „Bezahlt“): Im Ablauf „Automatisch“ beginnt jetzt die Fertigung. Der geplante
     * Versand und die Zustellung werden ab heute neu gerechnet, dann geht die Lieferung auf „In Fertigung“
     * (Kundenmail per Flow). Nur Lieferungen im Status „Offen“.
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
            $order = $this->orderRepository->search($criteria, $context)->first();
            if (!$order instanceof OrderEntity || $this->mode($order->getSalesChannelId()) !== ProductionState::MODE_AUTO) {
                return;
            }

            $delivery = $this->plan($order, $order->getSalesChannelId(), new \DateTimeImmutable(), $context, true);
            if ($delivery !== null) {
                $this->transition($delivery, ProductionState::ACTION_START, $context);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('WebseDeliveryTime: Status „In Fertigung“ nicht gesetzt: ' . $exception->getMessage(), ['transactionId' => $transactionId]);
        }
    }

    /**
     * Rechnet für die Produkte in Fertigung den geplanten Versand ab $now und speichert ihn an der ersten
     * Lieferung (Zusatzfelder). Mit $updateDeliveryDate auch die voraussichtliche Zustellung der Lieferung.
     *
     * @return ?string ID der Lieferung, wenn die Bestellung Produkte in Fertigung hat und die Lieferung „Offen“ ist
     */
    private function plan(OrderEntity $order, string $salesChannelId, \DateTimeImmutable $now, Context $context, bool $updateDeliveryDate): ?string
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
            return null;
        }
        $state = $delivery->getStateMachineState()?->getTechnicalName();
        if ($state !== null && $state !== OrderDeliveryStates::STATE_OPEN) {
            return null;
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

        return $delivery->getId();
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
