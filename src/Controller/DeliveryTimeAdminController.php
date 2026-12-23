<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Controller;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Webse\DeliveryTime\Calendar\HolidayCalendar;
use Webse\DeliveryTime\Checkout\WishDateService;
use Webse\DeliveryTime\Checkout\WishDateSubscriber;
use Webse\DeliveryTime\Pickware\DhlLabelSubscriber;
use Webse\DeliveryTime\Service\DeliveryTimeService;
use Webse\DeliveryTime\Service\HolidayService;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Admin-API für die Seite „Lieferzeit & Urlaub“.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class DeliveryTimeAdminController extends AbstractController
{
    public function __construct(
        private readonly HolidayService $holidayService,
        private readonly HolidayCalendar $holidayCalendar,
        private readonly DeliveryTimeService $deliveryTime,
        private readonly WishDateService $wishDates,
        private readonly Connection $connection,
        private readonly SystemConfigService $config,
    ) {
    }

    /**
     * Feiertage eines Landes und Jahres für die Vorschau im Tab „Feiertage“.
     */
    #[Route(path: '/api/_action/webse-delivery-time/holidays', name: 'api.action.webse-delivery-time.holidays', defaults: [PlatformRequest::ATTRIBUTE_ACL => ['system_config:read']], methods: ['GET'])]
    public function holidays(Request $request): JsonResponse
    {
        $countryId = (string) $request->query->get('countryId', '');
        $stateId = $request->query->get('stateId');
        $year = (int) $request->query->get('year', date('Y'));

        if (!Uuid::isValid($countryId) || $year < 2000 || $year > 2100) {
            return new JsonResponse(['errors' => [['detail' => 'countryId oder year ungültig']]], 400);
        }

        return new JsonResponse([
            'supported' => $this->supported($countryId),
            'holidays' => $this->holidayService->listForYear($countryId, \is_string($stateId) && $stateId !== '' ? $stateId : null, $year),
        ]);
    }

    /**
     * Bestellung → Lieferung: „Versand bis“ (und mit Wunschtermin „Versand ab“), aus dem Wunschtermin bzw.
     * dem spätesten Liefertermin der ersten Lieferung zurückgerechnet. Gilt auch für ältere Bestellungen.
     */
    #[Route(path: '/api/_action/webse-delivery-time/order/{orderId}/shipping-day', name: 'api.action.webse-delivery-time.order.shipping-day', defaults: [PlatformRequest::ATTRIBUTE_ACL => ['order:read']], methods: ['GET'])]
    public function shippingDay(string $orderId): JsonResponse
    {
        if (!Uuid::isValid($orderId)) {
            return new JsonResponse(['errors' => [['detail' => 'orderId ungültig']]], 400);
        }

        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(o.`sales_channel_id`)) AS `sales_channel_id`, o.`custom_fields`,
                    LOWER(HEX(d.`shipping_method_id`)) AS `shipping_method_id`, d.`shipping_date_latest`,
                    d.`custom_fields` AS `delivery_custom_fields`,
                    LOWER(HEX(a.`country_id`)) AS `country_id`, LOWER(HEX(a.`country_state_id`)) AS `state_id`,
                    smt.`custom_fields` AS `method_custom_fields`
               FROM `order` o
               JOIN `order_delivery` d ON d.`order_id` = o.`id` AND d.`order_version_id` = o.`version_id`
               LEFT JOIN `order_address` a ON a.`id` = d.`shipping_order_address_id` AND a.`version_id` = d.`shipping_order_address_version_id`
               LEFT JOIN `shipping_method_translation` smt ON smt.`shipping_method_id` = d.`shipping_method_id` AND smt.`language_id` = :language
              WHERE o.`id` = :id AND o.`version_id` = :version
              ORDER BY d.`created_at` ASC
              LIMIT 1',
            [
                'id' => Uuid::fromHexToBytes($orderId),
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'language' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            ],
        );
        if ($row === false || $row['country_id'] === null) {
            return new JsonResponse(['latest' => null, 'earliest' => null]);
        }

        $customFields = $this->decodeJson($row['custom_fields']);
        $deliveryFields = $this->decodeJson($row['delivery_custom_fields']);
        $methodFields = $this->decodeJson($row['method_custom_fields']);

        $pickwareDay = $this->day($customFields[WishDateSubscriber::PICKWARE_FIELD] ?? null);
        $wish = $this->day($customFields[WebseDeliveryTime::FIELD_WISH_DATE] ?? null) ?? $pickwareDay;
        $target = $wish
            ?? $this->day($deliveryFields[WishDateSubscriber::FIELD_ORIGINAL_LATEST] ?? null)
            ?? $this->day($row['shipping_date_latest']);
        if ($target === null) {
            return new JsonResponse(['latest' => null, 'earliest' => null]);
        }

        // DHL-Wunschtag gebucht: schon im Checkout (Pickware) oder beim Etikett vorbelegt.
        $dhl = false;
        if ($wish !== null && $row['shipping_method_id'] !== null) {
            $dhl = $pickwareDay !== null;
            if (!$dhl && $this->wishDates->isPickwareDhlCarrier($row['shipping_method_id'])) {
                $enabled = $this->config->get(WebseDeliveryTime::CONFIG_DOMAIN . DhlLabelSubscriber::CONFIG_KEY, $row['sales_channel_id']);
                $dhl = $enabled === null || filter_var($enabled, \FILTER_VALIDATE_BOOL);
            }
        }

        try {
            $window = $this->deliveryTime->shippingWindow(
                $row['sales_channel_id'],
                $row['country_id'],
                $row['state_id'],
                $row['shipping_method_id'],
                ($methodFields[WebseDeliveryTime::FIELD_SHIPPING_USE_SHOPWARE] ?? false) === true,
                new \DateTimeImmutable($target),
                $wish !== null,
                $dhl,
            );
        } catch (\Throwable) {
            $window = null;
        }

        return new JsonResponse([
            'latest' => $window['latest']?->format('Y-m-d'),
            'earliest' => $window !== null ? $window['earliest']?->format('Y-m-d') : null,
            'wish' => $wish !== null,
            'dhlPreferredDay' => $dhl,
        ]);
    }

    /** @return array<string, mixed> */
    private function decodeJson(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    private function day(mixed $value): ?string
    {
        $day = \is_string($value) ? substr($value, 0, 10) : '';

        return WishDateService::isDate($day) ? $day : null;
    }

    private function supported(string $countryId): bool
    {
        $iso = $this->holidayService->countryIso($countryId);

        return $iso !== null && $this->holidayCalendar->supports($iso);
    }
}
