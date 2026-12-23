<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Webse\DeliveryTime\Calculation\DeliveryDateCalculator;
use Webse\DeliveryTime\Calculation\DeliveryEstimate;
use Webse\DeliveryTime\Calculation\DeliveryInput;
use Webse\DeliveryTime\Calculation\DeliveryRequest;
use Webse\DeliveryTime\Calendar\WorkdayCalendar;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Liefertermin für eine Lieferung: Einstellungen des Verkaufskanals, Urlaub, Feiertage im Lager-
 * und im Lieferland und die Transportzeit je Land und Versandart. Ergebnisse der Datenbank werden je
 * Anfrage zwischengespeichert, weil der Warenkorb mehrfach rechnet.
 */
class DeliveryTimeService
{
    private const WEEKDAY_KEYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /** @var array<string, array<string, mixed>> */
    private array $settings = [];

    /** @var array<string, array<string, array{min: ?int, max: ?int, saturday: ?bool}>> */
    private array $transits = [];

    /** @var array<string, list<array{0: string, 1: string}>> */
    private array $vacations = [];

    /** @var array<string, list<string>> */
    private array $holidays = [];

    public function __construct(
        private readonly SystemConfigService $config,
        private readonly Connection $connection,
        private readonly HolidayService $holidayService,
        private readonly DeliveryDateCalculator $calculator,
    ) {
    }

    /**
     * null, wenn das Plugin für diese Lieferung nicht rechnen kann (kein Land, keine Transportzeit);
     * dann bleibt es bei der Shopware-Rechnung.
     */
    public function estimate(string $salesChannelId, DeliveryInput $input, ?\DateTimeImmutable $now = null): ?DeliveryEstimate
    {
        if ($input->countryId === null) {
            return null;
        }

        $settings = $this->settings($salesChannelId);
        $now = ($now ?? new \DateTimeImmutable())->setTimezone($settings['timezone']);

        if ($input->useShippingMethodTime) {
            // Versandart mit Shopware-Lieferzeit (z. B. Abholung): keine Transportzeit.
            $handling = $input->shippingMethodTime ?? $input->productTime ?? [$settings['handlingMin'], $settings['handlingMax'], DeliveryRequest::UNIT_DAY];
            $transit = ['min' => 0, 'max' => 0, 'saturday' => false];
        } else {
            $transit = $this->transit($input->countryId, $input->shippingMethodId);
            if ($transit === null) {
                return null;
            }
            $handling = $input->productTime ?? [$settings['handlingMin'], $settings['handlingMax'], DeliveryRequest::UNIT_DAY];
        }

        // Produkt in Fertigung: Herstellungszeit ersetzt die Lieferzeit des Produkts (Bearbeitungszeit),
        // Transportzeit kommt dazu (Christian 19.12.2026).
        $manufacturingMin = 0;
        $manufacturingMax = 0;
        if ($input->manufacturing !== null) {
            $manufacturingMin = max(0, (int) ($input->manufacturing[0] ?? $settings['manufacturingMin']));
            $manufacturingMax = max($manufacturingMin, (int) ($input->manufacturing[1] ?? $input->manufacturing[0] ?? $settings['manufacturingMax']));
            $handling = [0, 0, DeliveryRequest::UNIT_DAY];
        }

        $years = [(int) $now->format('Y'), (int) $now->format('Y') + 1];

        $shipping = new WorkdayCalendar(
            $settings['weekdays'],
            $settings['warehouseCountryId'] !== null
                ? $this->holidays($settings['warehouseCountryId'], $settings['warehouseStateId'], $years)
                : [],
            $this->vacations($salesChannelId),
        );

        $deliveryDays = $transit['saturday'] ? [1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5];
        $delivery = new WorkdayCalendar(
            $deliveryDays,
            $this->holidays($input->countryId, $input->countryStateId, $years),
        );

        $request = new DeliveryRequest(
            $now,
            $handling[0],
            $handling[1],
            $handling[2],
            $transit['min'],
            $transit['max'],
            $settings['cutoffs'][(int) $now->format('N')] ?? null,
            $input->manufacturing !== null ? null : $input->restockDays,
            $input->releaseDate,
            $manufacturingMin,
            $manufacturingMax,
        );

        return $this->calculator->calculate($request, $shipping, $delivery);
    }

    /**
     * Mögliche Wunschtermine: Zustelltage im Lieferland, an denen ein Paket ankommen kann, das an einem
     * Versandtag ab $shippingFrom verschickt wird (Transportzeit min. bis max.). Tage, die nur mit Versand
     * im Urlaub oder an einem Feiertag im Lager erreichbar wären, fallen weg. Höchstens $count Tage.
     *
     * @return list<\DateTimeImmutable>
     */
    public function wishDates(
        string $salesChannelId,
        string $countryId,
        ?string $stateId,
        ?string $shippingMethodId,
        bool $useShippingMethodTime,
        \DateTimeImmutable $shippingFrom,
        \DateTimeImmutable $notBefore,
        int $count,
    ): array {
        if ($count <= 0) {
            return [];
        }
        $settings = $this->settings($salesChannelId);
        if ($useShippingMethodTime) {
            $transit = ['min' => 0, 'max' => 0, 'saturday' => false];
        } else {
            $transit = $this->transit($countryId, $shippingMethodId);
            if ($transit === null) {
                return [];
            }
        }

        $from = $shippingFrom->setTime(0, 0);
        $years = [(int) $from->format('Y'), (int) $from->format('Y') + 1];
        $shipping = new WorkdayCalendar(
            $settings['weekdays'],
            $settings['warehouseCountryId'] !== null
                ? $this->holidays($settings['warehouseCountryId'], $settings['warehouseStateId'], $years)
                : [],
            $this->vacations($salesChannelId),
        );
        $delivery = new WorkdayCalendar(
            $transit['saturday'] ? [1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5],
            $this->holidays($countryId, $stateId, $years),
        );

        // Für jeden Versandtag das Zustellfenster bestimmen; ein Tag ist möglich, wenn er in einem Fenster liegt.
        $possible = [];
        $day = $shipping->onOrAfter($from);
        $limit = $notBefore->setTime(0, 0);
        for ($i = 0; $i < 400 && \count($possible) < $count + 1; ++$i) {
            $earliest = $this->addDeliveryDays($delivery, $day, $transit['min']);
            $latest = $this->addDeliveryDays($delivery, $day, $transit['max']);
            for ($cursor = $earliest; $cursor <= $latest; $cursor = $cursor->modify('+1 day')) {
                if ($cursor >= $limit && $delivery->isOpen($cursor)) {
                    $possible[$cursor->format('Y-m-d')] = $cursor;
                }
            }
            $day = $shipping->onOrAfter($day->modify('+1 day'));
        }
        ksort($possible);

        return \array_slice(array_values($possible), 0, $count);
    }

    /**
     * Versandtag für eine Bestellung, vom Zieltermin zurückgerechnet (Bestellung in der Administration):
     * - latest: spätester Versandtag, an dem das Paket auch mit der längsten Transportzeit bis zum Ziel ankommt;
     * - earliest: nur mit Wunschtermin, frühester sinnvoller Versandtag. Ohne DHL-Wunschtag der Tag, ab dem das
     *   Paket auch mit der kürzesten Transportzeit nicht vor dem Wunschtermin ankommt; mit DHL-Wunschtag
     *   (DHL lagert ein) 6 Werktage vorher, und latest höchstens 2 Werktage vorher.
     * Werktage für DHL: Montag bis Samstag ohne Feiertage im Lieferland. null, wenn keine Transportzeit hinterlegt ist.
     *
     * @return array{latest: \DateTimeImmutable, earliest: ?\DateTimeImmutable}|null
     */
    public function shippingWindow(
        string $salesChannelId,
        string $countryId,
        ?string $stateId,
        ?string $shippingMethodId,
        bool $useShippingMethodTime,
        \DateTimeImmutable $target,
        bool $isWish,
        bool $dhlPreferredDay,
    ): ?array {
        $settings = $this->settings($salesChannelId);
        if ($useShippingMethodTime) {
            $transit = ['min' => 0, 'max' => 0, 'saturday' => false];
        } else {
            $transit = $this->transit($countryId, $shippingMethodId);
            if ($transit === null) {
                return null;
            }
        }

        $target = $target->setTime(0, 0);
        $years = [(int) $target->format('Y') - 1, (int) $target->format('Y')];
        $shipping = new WorkdayCalendar(
            $settings['weekdays'],
            $settings['warehouseCountryId'] !== null
                ? $this->holidays($settings['warehouseCountryId'], $settings['warehouseStateId'], $years)
                : [],
            $this->vacations($salesChannelId),
        );
        $holidays = $this->holidays($countryId, $stateId, $years);
        $delivery = new WorkdayCalendar($transit['saturday'] ? [1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5], $holidays);
        $dhl = new WorkdayCalendar([1, 2, 3, 4, 5, 6], $holidays);
        $dhlPreferredDay = $dhlPreferredDay && $isWish;

        $latest = null;
        $earliest = null;
        for ($day = $target, $i = 0; $i < 90; ++$i, $day = $day->modify('-1 day')) {
            if (!$shipping->isOpen($day)) {
                continue;
            }
            $arrives = $this->addDeliveryDays($delivery, $day, $transit['max']) <= $target;
            if ($dhlPreferredDay) {
                $arrives = $arrives && $this->addDeliveryDays($dhl, $day, 2) <= $target;
            }
            if ($latest === null && $arrives) {
                $latest = $day;
            }
            if (!$isWish) {
                if ($latest !== null) {
                    break;
                }
                continue;
            }
            $tooEarly = $dhlPreferredDay
                ? $this->addDeliveryDays($dhl, $day, 6) < $target
                : $this->addDeliveryDays($delivery, $day, $transit['min']) < $target;
            if ($tooEarly) {
                break;
            }
            $earliest = $day;
        }

        if ($latest === null) {
            return null;
        }

        return ['latest' => $latest, 'earliest' => $earliest !== null && $earliest <= $latest ? $earliest : null];
    }

    /**
     * Werktage (Mo–Fr ohne Feiertage im Lieferland) von heute bis $day, für „Lieferzeitraum: 6–9 Werktage“.
     */
    public function workdaysUntil(string $salesChannelId, string $countryId, ?string $stateId, \DateTimeImmutable $day, ?\DateTimeImmutable $now = null): int
    {
        $settings = $this->settings($salesChannelId);
        $today = ($now ?? new \DateTimeImmutable())->setTimezone($settings['timezone'])->setTime(0, 0);
        $target = $day->setTime(0, 0);
        $years = [(int) $today->format('Y'), (int) $today->format('Y') + 1];
        $calendar = new WorkdayCalendar([1, 2, 3, 4, 5], $this->holidays($countryId, $stateId, $years));

        $count = 0;
        for ($cursor = $today->modify('+1 day'); $cursor <= $target && $count < 400; $cursor = $cursor->modify('+1 day')) {
            if ($calendar->isOpen($cursor)) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Bis wann bestellt werden muss, damit dieser Termin gilt: Annahmeschluss am Bestelltag (heute oder,
     * nach Annahmeschluss bzw. am Wochenende, der nächste Versandtag). null ohne Annahmeschluss an dem Tag.
     */
    public function orderDeadline(string $salesChannelId, DeliveryEstimate $estimate): ?\DateTimeImmutable
    {
        if ($estimate->cutoff !== null) {
            return $estimate->cutoff;
        }
        $settings = $this->settings($salesChannelId);
        $time = $settings['cutoffs'][(int) $estimate->orderDay->format('N')] ?? null;
        if ($time === null || !preg_match('/^(\d{1,2}):(\d{2})$/', $time, $match)) {
            return null;
        }

        return $estimate->orderDay->setTimezone($settings['timezone'])->setTime((int) $match[1], (int) $match[2]);
    }

    /**
     * Verschiebt ein Urlaub diesen Termin? Ja, wenn ein Urlaubszeitraum zwischen Bestelltag und spätestem
     * Versandtag liegt (für „Lieferzeitraum wegen Urlaub“).
     */
    public function affectedByVacation(string $salesChannelId, DeliveryEstimate $estimate): bool
    {
        $from = $estimate->orderDay->format('Y-m-d');
        $to = $estimate->shippingLatest->format('Y-m-d');
        foreach ($this->vacations($salesChannelId) as [$start, $end]) {
            if ($start <= $to && $end >= $from) {
                return true;
            }
        }

        return false;
    }

    /**
     * Erster Versandtag nach $day (Versandtage, Feiertage im Lager, Urlaub), z. B. „versand ab“ nach dem Urlaub.
     */
    public function nextShippingDay(string $salesChannelId, \DateTimeImmutable $day): \DateTimeImmutable
    {
        $settings = $this->settings($salesChannelId);
        $years = [(int) $day->format('Y'), (int) $day->format('Y') + 1];
        $calendar = new WorkdayCalendar(
            $settings['weekdays'],
            $settings['warehouseCountryId'] !== null
                ? $this->holidays($settings['warehouseCountryId'], $settings['warehouseStateId'], $years)
                : [],
            $this->vacations($salesChannelId),
        );

        return $calendar->onOrAfter($day->modify('+1 day'));
    }

    /**
     * Transportzeit: Werte der Versandart, leere Werte aus dem Standard des Landes.
     *
     * @return ?array{min: int, max: int, saturday: bool}
     */
    public function transit(string $countryId, ?string $shippingMethodId): ?array
    {
        if (!isset($this->transits[$countryId])) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`shipping_method_id`)) AS `method`, `min_days`, `max_days`, `saturday_delivery`
                   FROM `webse_delivery_transit` WHERE `country_id` = :country',
                ['country' => Uuid::fromHexToBytes($countryId)],
            );
            $map = [];
            foreach ($rows as $row) {
                $map[(string) ($row['method'] ?? '')] = [
                    'min' => $row['min_days'] !== null ? (int) $row['min_days'] : null,
                    'max' => $row['max_days'] !== null ? (int) $row['max_days'] : null,
                    'saturday' => $row['saturday_delivery'] !== null ? (bool) $row['saturday_delivery'] : null,
                ];
            }
            $this->transits[$countryId] = $map;
        }

        $default = $this->transits[$countryId][''] ?? null;
        $method = $shippingMethodId !== null ? ($this->transits[$countryId][strtolower($shippingMethodId)] ?? null) : null;

        $min = $method['min'] ?? $default['min'] ?? null;
        $max = $method['max'] ?? $default['max'] ?? null;
        if ($min === null && $max === null) {
            return null;
        }
        $min ??= $max;
        $max ??= $min;

        return [
            'min' => (int) $min,
            'max' => max((int) $min, (int) $max),
            'saturday' => (bool) ($method['saturday'] ?? $default['saturday'] ?? false),
        ];
    }

    /**
     * @return array{weekdays: list<int>, cutoffs: array<int, ?string>, handlingMin: int, handlingMax: int, manufacturingMin: int, manufacturingMax: int, warehouseCountryId: ?string, warehouseStateId: ?string, timezone: \DateTimeZone}
     */
    public function settings(string $salesChannelId): array
    {
        if (isset($this->settings[$salesChannelId])) {
            return $this->settings[$salesChannelId];
        }

        $get = fn (string $key) => $this->config->get(WebseDeliveryTime::CONFIG_DOMAIN . $key, $salesChannelId);

        $weekdays = array_values(array_filter(
            array_map('intval', (array) ($get('shippingWeekdays') ?? [1, 2, 3, 4, 5])),
            static fn (int $day): bool => $day >= 1 && $day <= 7,
        ));
        if ($weekdays === []) {
            $weekdays = [1, 2, 3, 4, 5];
        }

        $cutoffs = [];
        foreach (self::WEEKDAY_KEYS as $number => $name) {
            $value = $get('cutoff' . $name);
            $cutoffs[$number] = \is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        try {
            $timezone = new \DateTimeZone((string) ($get('timezone') ?: 'Europe/Berlin'));
        } catch (\Exception) {
            $timezone = new \DateTimeZone('Europe/Berlin');
        }

        $handlingMin = max(0, (int) ($get('handlingMin') ?? 1));
        $handlingMax = max($handlingMin, (int) ($get('handlingMax') ?? 2));
        $manufacturingMin = max(0, (int) ($get('manufacturingMin') ?? 10));
        $manufacturingMax = max($manufacturingMin, (int) ($get('manufacturingMax') ?? 15));
        $country = $get('warehouseCountryId');
        $state = $get('warehouseStateId');

        return $this->settings[$salesChannelId] = [
            'weekdays' => $weekdays,
            'cutoffs' => $cutoffs,
            'handlingMin' => $handlingMin,
            'handlingMax' => $handlingMax,
            'manufacturingMin' => $manufacturingMin,
            'manufacturingMax' => $manufacturingMax,
            'warehouseCountryId' => \is_string($country) && Uuid::isValid($country) ? $country : null,
            'warehouseStateId' => \is_string($state) && Uuid::isValid($state) ? $state : null,
            'timezone' => $timezone,
        ];
    }

    /**
     * Gesperrte Versandzeiträume aus dem Urlaub (alle Verkaufskanäle und dieser). Mit „letzter
     * Versandtag“ beginnt die Sperre am Tag danach.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function vacations(string $salesChannelId): array
    {
        if (isset($this->vacations[$salesChannelId])) {
            return $this->vacations[$salesChannelId];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT `date_from`, `date_to`, `last_shipping_date`
               FROM `webse_delivery_vacation`
              WHERE `active` = 1
                AND `date_to` >= CURRENT_DATE()
                AND (`sales_channel_id` IS NULL OR `sales_channel_id` = :channel)',
            ['channel' => Uuid::fromHexToBytes($salesChannelId)],
        );

        $ranges = [];
        foreach ($rows as $row) {
            $from = substr((string) $row['date_from'], 0, 10);
            $to = substr((string) $row['date_to'], 0, 10);
            if ($row['last_shipping_date'] !== null) {
                $from = (new \DateTimeImmutable(substr((string) $row['last_shipping_date'], 0, 10)))->modify('+1 day')->format('Y-m-d');
            }
            if ($from <= $to) {
                $ranges[] = [$from, $to];
            }
        }

        return $this->vacations[$salesChannelId] = $ranges;
    }

    private function addDeliveryDays(WorkdayCalendar $delivery, \DateTimeImmutable $shippingDay, int $days): \DateTimeImmutable
    {
        if ($days === 0) {
            return $shippingDay;
        }
        $day = $shippingDay;
        for ($i = 0; $i < $days; ++$i) {
            $day = $delivery->onOrAfter($day->modify('+1 day'));
        }

        return $day;
    }

    /**
     * @param list<int> $years
     *
     * @return list<string>
     */
    private function holidays(string $countryId, ?string $stateId, array $years): array
    {
        $key = $countryId . '|' . ($stateId ?? '') . '|' . implode(',', $years);

        return $this->holidays[$key] ??= $this->holidayService->closedDays($countryId, $stateId, $years);
    }
}
