<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Checkout;

use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Delivery\Struct\Delivery;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\RequestStack;
use Webse\DeliveryTime\Service\DeliveryTimeService;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Wunschliefertermin in Warenkorb und Checkout: welche Tage wählbar sind, was der Kunde gewählt hat
 * (in der Session, damit die Wahl Seitenwechsel und das Umstellen der Versandart übersteht) und ob der
 * gewählte Tag beim Bestellen noch gilt.
 *
 * Bei DHL-Versandarten mit dem Wunschtag von Pickware DHL zeigt das Plugin kein eigenes Feld. Dort
 * blendet es im Pickware-Formular die Tage vor dem frühesten Wunschtermin aus (siehe Template).
 */
class WishDateService
{
    public const SESSION_KEY = 'webseDeliveryWishDate';
    public const REQUEST_FIELD = 'webseDeliveryWishDate';

    /** @var array<string, bool> */
    private array $dhlMethods = [];

    public function __construct(
        private readonly DeliveryTimeService $service,
        private readonly SystemConfigService $config,
        private readonly Connection $connection,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function enabled(SalesChannelContext $context): bool
    {
        return $this->config->getBool(WebseDeliveryTime::CONFIG_DOMAIN . 'wishDateEnabled', $context->getSalesChannelId());
    }

    public function required(SalesChannelContext $context): bool
    {
        return $this->config->getBool(WebseDeliveryTime::CONFIG_DOMAIN . 'wishDateRequired', $context->getSalesChannelId());
    }

    /**
     * Alles, was die Storefront braucht. null, wenn es für diesen Warenkorb keinen Wunschtermin gibt
     * (ausgeschaltet, keine berechnete Lieferung, keine Tage).
     *
     * @return ?array{dates: list<\DateTimeImmutable>, selected: ?string, required: bool, dhl: bool, earliest: string}
     */
    public function view(Cart $cart, SalesChannelContext $context): ?array
    {
        if (!$this->enabled($context)) {
            return null;
        }
        $dates = $this->dates($cart, $context);
        if ($dates === []) {
            return null;
        }

        $delivery = $cart->getDeliveries()->first();
        $dhl = $delivery !== null && $this->isPickwareDhl($delivery->getShippingMethod()->getId());

        $selected = $this->selected();
        $keys = array_map(static fn (\DateTimeImmutable $d): string => $d->format('Y-m-d'), $dates);
        if ($selected !== null && !\in_array($selected, $keys, true)) {
            $selected = null;
        }

        return [
            'dates' => $dates,
            'selected' => $selected,
            'required' => $this->required($context) && !$dhl,
            'dhl' => $dhl,
            'earliest' => $keys[0],
        ];
    }

    /**
     * @return list<\DateTimeImmutable>
     */
    public function dates(Cart $cart, SalesChannelContext $context, ?int $count = null): array
    {
        $delivery = $cart->getDeliveries()->first();
        if (!$delivery instanceof Delivery) {
            return [];
        }
        $base = $delivery->getExtension(DeliveryDateProcessor::EXTENSION);
        if (!$base instanceof ArrayStruct || !\is_string($base->get('shippingFrom'))) {
            return [];
        }

        try {
            $shippingFrom = new \DateTimeImmutable((string) $base->get('shippingFrom'));
        } catch (\Exception) {
            return [];
        }

        $location = $delivery->getLocation();
        $count ??= max(1, min(60, $this->config->getInt(WebseDeliveryTime::CONFIG_DOMAIN . 'wishDateDays', $context->getSalesChannelId()) ?: 14));

        return $this->service->wishDates(
            $context->getSalesChannelId(),
            $location->getCountry()->getId(),
            $location->getState()?->getId(),
            $delivery->getShippingMethod()->getId(),
            (bool) $base->get('useShippingMethodTime'),
            $shippingFrom,
            // Nie vor dem Termin, den Warenkorb und Checkout ohnehin nennen.
            \DateTimeImmutable::createFromInterface($delivery->getDeliveryDate()->getEarliest()),
            $count,
        );
    }

    /**
     * Der gewählte Tag, wenn er für diesen Warenkorb noch wählbar ist. Das Feld aus dem Bestellformular
     * hat Vorrang vor der Session.
     */
    public function resolve(Cart $cart, SalesChannelContext $context): ?string
    {
        if (!$this->enabled($context)) {
            return null;
        }
        $delivery = $cart->getDeliveries()->first();
        if ($delivery === null || $this->isPickwareDhl($delivery->getShippingMethod()->getId())) {
            return null;
        }

        $request = $this->requestStack->getCurrentRequest();
        $value = $request?->request->get(self::REQUEST_FIELD);
        $value = \is_string($value) && $value !== '' ? $value : $this->selected();
        if ($value === null) {
            return null;
        }

        foreach ($this->dates($cart, $context) as $date) {
            if ($date->format('Y-m-d') === $value) {
                return $value;
            }
        }

        return null;
    }

    public function selected(): ?string
    {
        $session = $this->session();
        $value = $session?->get(self::SESSION_KEY);

        return \is_string($value) && self::isDate($value) ? $value : null;
    }

    public function store(?string $date): void
    {
        $session = $this->session();
        if ($session === null) {
            return;
        }
        if ($date === null || !self::isDate($date)) {
            $session->remove(self::SESSION_KEY);

            return;
        }
        $session->set(self::SESSION_KEY, $date);
    }

    public static function isDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Versandart mit dem Wunschtag von Pickware DHL? Nur, wenn Pickware DHL aktiv ist, die Versandart den
     * Carrier DHL hat und dort der Wunschtag eingeschaltet ist (storefront_config.showPreferredDay).
     */
    /**
     * Versandart mit Carrier DHL in Pickware DHL (aktiv), unabhängig vom Wunschtag im Checkout. Dort kann der
     * Wunschtag beim Etikett gebucht werden. Ohne Pickware false.
     */
    public function isPickwareDhlCarrier(string $shippingMethodId): bool
    {
        try {
            if (!(bool) $this->connection->fetchOne('SELECT `active` FROM `plugin` WHERE `name` = :name', ['name' => 'PickwareDhl'])) {
                return false;
            }
            $carrier = $this->connection->fetchOne(
                'SELECT `carrier_technical_name` FROM `pickware_shipping_shipping_method_config` WHERE `shipping_method_id` = :id',
                ['id' => Uuid::fromHexToBytes($shippingMethodId)],
            );

            return strtolower((string) $carrier) === 'dhl';
        } catch (\Throwable) {
            return false;
        }
    }

    public function isPickwareDhl(string $shippingMethodId): bool
    {
        if (isset($this->dhlMethods[$shippingMethodId])) {
            return $this->dhlMethods[$shippingMethodId];
        }

        $result = false;
        try {
            $active = $this->connection->fetchOne(
                'SELECT `active` FROM `plugin` WHERE `name` = :name',
                ['name' => 'PickwareDhl'],
            );
            if ((bool) $active) {
                $row = $this->connection->fetchAssociative(
                    'SELECT `carrier_technical_name`, `storefront_config` FROM `pickware_shipping_shipping_method_config`
                      WHERE `shipping_method_id` = :id',
                    ['id' => Uuid::fromHexToBytes($shippingMethodId)],
                );
                if ($row !== false && strtolower((string) $row['carrier_technical_name']) === 'dhl') {
                    $config = json_decode((string) ($row['storefront_config'] ?? ''), true);
                    $result = \is_array($config) && ($config['showPreferredDay'] ?? false) === true;
                }
            }
        } catch (\Throwable) {
            $result = false;
        }

        return $this->dhlMethods[$shippingMethodId] = $result;
    }

    private function session(): ?\Symfony\Component\HttpFoundation\Session\SessionInterface
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || !$request->hasSession()) {
            return null;
        }

        return $request->getSession();
    }
}
