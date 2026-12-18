<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;
use Webse\DeliveryTime\Calendar\HolidayCalendar;

/**
 * Feiertage eines Landes (und Bundeslands) für ein Jahr: gerechnete gesetzliche Feiertage plus
 * eigene Einträge aus der Administration, abzüglich der dort abgeschalteten.
 */
class HolidayService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly HolidayCalendar $calendar,
    ) {
    }

    /**
     * @return list<array{date: string, name: string, source: string, excluded: bool, id: ?string}>
     */
    public function listForYear(string $countryId, ?string $stateId, int $year): array
    {
        $iso = $this->countryIso($countryId);
        if ($iso === null) {
            return [];
        }

        $stateCode = null;
        if ($stateId !== null && Uuid::isValid($stateId)) {
            $code = $this->connection->fetchOne(
                'SELECT `short_code` FROM `country_state` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes($stateId)],
            );
            $stateCode = \is_string($code) ? $code : null;
        }

        $result = [];
        foreach ($this->calendar->holidays($iso, $stateCode, $year) as $date => $name) {
            $result[$date] = ['date' => $date, 'name' => $name, 'source' => 'computed', 'excluded' => false, 'id' => null];
        }

        foreach ($this->customEntries($countryId, $stateId) as $row) {
            $date = $this->dateInYear((string) $row['date'], (bool) $row['recurring'], $year);
            if ($date === null) {
                continue;
            }
            if ((bool) $row['excluded']) {
                if (isset($result[$date])) {
                    $result[$date]['excluded'] = true;
                    $result[$date]['id'] = Uuid::fromBytesToHex((string) $row['id']);
                }

                continue;
            }
            $result[$date] = [
                'date' => $date,
                'name' => (string) $row['name'],
                'source' => 'custom',
                'excluded' => false,
                'id' => Uuid::fromBytesToHex((string) $row['id']),
            ];
        }

        ksort($result);

        return array_values($result);
    }

    public function countryIso(string $countryId): ?string
    {
        if (!Uuid::isValid($countryId)) {
            return null;
        }

        $iso = $this->connection->fetchOne(
            'SELECT `iso` FROM `country` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($countryId)],
        );

        return \is_string($iso) && $iso !== '' ? $iso : null;
    }

    /**
     * Freie Tage (Y-m-d) für die Terminrechnung, für mehrere Jahre.
     *
     * @param list<int> $years
     *
     * @return list<string>
     */
    public function closedDays(string $countryId, ?string $stateId, array $years): array
    {
        $days = [];
        foreach ($years as $year) {
            foreach ($this->listForYear($countryId, $stateId, $year) as $holiday) {
                if (!$holiday['excluded']) {
                    $days[] = $holiday['date'];
                }
            }
        }

        return $days;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function customEntries(string $countryId, ?string $stateId): array
    {
        $states = [null];
        if ($stateId !== null && Uuid::isValid($stateId)) {
            $states[] = Uuid::fromHexToBytes($stateId);
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT `id`, `country_state_id`, `date`, `name`, `recurring`, `excluded`
               FROM `webse_delivery_holiday`
              WHERE `country_id` = :country',
            ['country' => Uuid::fromHexToBytes($countryId)],
        );

        // Einträge ohne Bundesland gelten im ganzen Land, die übrigen nur im gewählten Bundesland.
        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => \in_array($row['country_state_id'], $states, true),
        ));
    }

    private function dateInYear(string $date, bool $recurring, int $year): ?string
    {
        $date = substr($date, 0, 10);
        if (!$recurring) {
            return (int) substr($date, 0, 4) === $year ? $date : null;
        }

        $candidate = \sprintf('%04d-%s', $year, substr($date, 5, 5));

        return checkdate((int) substr($candidate, 5, 2), (int) substr($candidate, 8, 2), $year) ? $candidate : null;
    }
}
