<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Calendar;

/**
 * Ein Kalender für Versand- oder Zustelltage: erlaubte Wochentage, freie Einzeltage (Feiertage)
 * und gesperrte Zeiträume (Urlaub). Alle Daten sind reine Kalendertage ohne Uhrzeit.
 */
final class WorkdayCalendar
{
    /** @var array<int, true> */
    private array $weekdays = [];

    /** @var array<string, true> */
    private array $closedDays = [];

    /**
     * @param list<int> $weekdays ISO-Wochentage, 1 = Montag … 7 = Sonntag
     * @param list<string> $closedDays Tage im Format Y-m-d
     * @param list<array{0: string, 1: string}> $closedRanges Zeiträume [von, bis] im Format Y-m-d, beide einschließlich
     */
    public function __construct(
        array $weekdays,
        array $closedDays = [],
        private readonly array $closedRanges = [],
    ) {
        foreach ($weekdays as $weekday) {
            if ($weekday >= 1 && $weekday <= 7) {
                $this->weekdays[$weekday] = true;
            }
        }
        foreach ($closedDays as $day) {
            $this->closedDays[$day] = true;
        }
    }

    public function isOpen(\DateTimeImmutable $day): bool
    {
        if (!isset($this->weekdays[(int) $day->format('N')])) {
            return false;
        }

        $date = $day->format('Y-m-d');
        if (isset($this->closedDays[$date])) {
            return false;
        }

        foreach ($this->closedRanges as [$from, $to]) {
            if ($date >= $from && $date <= $to) {
                return false;
            }
        }

        return true;
    }

    /**
     * Der Tag selbst, wenn er offen ist, sonst der nächste offene Tag.
     */
    public function onOrAfter(\DateTimeImmutable $day): \DateTimeImmutable
    {
        $this->assertHasOpenWeekday();
        $day = $day->setTime(0, 0);
        // Urlaub und Feiertage können lange dauern, ein Jahr reicht als Grenze.
        for ($i = 0; $i < 370; ++$i) {
            if ($this->isOpen($day)) {
                return $day;
            }
            $day = $day->modify('+1 day');
        }

        throw new \RuntimeException('Kein offener Tag innerhalb eines Jahres gefunden.');
    }

    /**
     * Zählt $count offene Tage nach $day weiter. Bei 0 der Tag selbst bzw. der nächste offene Tag.
     */
    public function addOpenDays(\DateTimeImmutable $day, int $count): \DateTimeImmutable
    {
        $day = $this->onOrAfter($day);
        for ($i = 0; $i < $count; ++$i) {
            $day = $this->onOrAfter($day->modify('+1 day'));
        }

        return $day;
    }

    private function assertHasOpenWeekday(): void
    {
        if ($this->weekdays === []) {
            throw new \RuntimeException('Im Kalender ist kein Wochentag offen.');
        }
    }
}
