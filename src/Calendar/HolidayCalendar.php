<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Calendar;

/**
 * Gesetzliche Feiertage, ohne Abhängigkeit von Shopware oder PHP-Erweiterungen.
 *
 * Deutschland bundesweit und je Bundesland (Kürzel wie in Shopware: DE-BY usw.), Österreich
 * bundesweit, Schweiz nur die in fast allen Kantonen geltenden Tage. Feiertage, die nur in
 * einzelnen Gemeinden gelten (z. B. Mariä Himmelfahrt in Teilen Bayerns, Augsburger Friedensfest),
 * fehlen bewusst und werden in der Administration als eigene Feiertage gepflegt.
 */
final class HolidayCalendar
{
    public const SUPPORTED_COUNTRIES = ['DE', 'AT', 'CH'];

    public const GERMAN_STATES = [
        'DE-BW', 'DE-BY', 'DE-BE', 'DE-BB', 'DE-HB', 'DE-HH', 'DE-HE', 'DE-MV',
        'DE-NI', 'DE-NW', 'DE-RP', 'DE-SL', 'DE-SN', 'DE-ST', 'DE-SH', 'DE-TH',
    ];

    /**
     * Ostersonntag nach dem Gregorianischen Kalender (Algorithmus nach Gauß/Lichtenberg).
     */
    public static function easterSunday(int $year): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return new \DateTimeImmutable(\sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    public function supports(string $countryIso): bool
    {
        return \in_array(strtoupper($countryIso), self::SUPPORTED_COUNTRIES, true);
    }

    /**
     * @return array<string, string> Datum (Y-m-d) => Name, nach Datum sortiert
     */
    public function holidays(string $countryIso, ?string $stateCode, int $year): array
    {
        $countryIso = strtoupper($countryIso);
        $stateCode = $stateCode !== null ? strtoupper($stateCode) : null;

        $days = match ($countryIso) {
            'DE' => $this->germany($stateCode, $year),
            'AT' => $this->austria($year),
            'CH' => $this->switzerland($year),
            default => [],
        };

        ksort($days);

        return $days;
    }

    /**
     * @return array<string, string>
     */
    private function germany(?string $state, int $year): array
    {
        $easter = self::easterSunday($year);

        $days = [
            $this->fixed($year, 1, 1) => 'Neujahr',
            $this->offset($easter, -2) => 'Karfreitag',
            $this->offset($easter, 1) => 'Ostermontag',
            $this->fixed($year, 5, 1) => 'Tag der Arbeit',
            $this->offset($easter, 39) => 'Christi Himmelfahrt',
            $this->offset($easter, 50) => 'Pfingstmontag',
            $this->fixed($year, 10, 3) => 'Tag der Deutschen Einheit',
            $this->fixed($year, 12, 25) => '1. Weihnachtstag',
            $this->fixed($year, 12, 26) => '2. Weihnachtstag',
        ];

        if ($state === null) {
            return $days;
        }

        $in = static fn (string ...$states): bool => \in_array($state, $states, true);

        if ($in('DE-BW', 'DE-BY', 'DE-ST')) {
            $days[$this->fixed($year, 1, 6)] = 'Heilige Drei Könige';
        }
        if ($in('DE-BE') && $year >= 2019 || $in('DE-MV') && $year >= 2023) {
            $days[$this->fixed($year, 3, 8)] = 'Internationaler Frauentag';
        }
        if ($in('DE-BB')) {
            $days[$easter->format('Y-m-d')] = 'Ostersonntag';
            $days[$this->offset($easter, 49)] = 'Pfingstsonntag';
        }
        if ($in('DE-BW', 'DE-BY', 'DE-HE', 'DE-NW', 'DE-RP', 'DE-SL')) {
            $days[$this->offset($easter, 60)] = 'Fronleichnam';
        }
        if ($in('DE-SL')) {
            $days[$this->fixed($year, 8, 15)] = 'Mariä Himmelfahrt';
        }
        if ($in('DE-TH') && $year >= 2019) {
            $days[$this->fixed($year, 9, 20)] = 'Weltkindertag';
        }
        if ($in('DE-BB', 'DE-MV', 'DE-SN', 'DE-ST', 'DE-TH') || $in('DE-HB', 'DE-HH', 'DE-NI', 'DE-SH') && $year >= 2018) {
            $days[$this->fixed($year, 10, 31)] = 'Reformationstag';
        }
        if ($in('DE-BW', 'DE-BY', 'DE-NW', 'DE-RP', 'DE-SL')) {
            $days[$this->fixed($year, 11, 1)] = 'Allerheiligen';
        }
        if ($in('DE-SN')) {
            // Mittwoch vor dem 23. November
            $day = new \DateTimeImmutable(\sprintf('%04d-11-22', $year));
            while ((int) $day->format('N') !== 3) {
                $day = $day->modify('-1 day');
            }
            $days[$day->format('Y-m-d')] = 'Buß- und Bettag';
        }

        return $days;
    }

    /**
     * @return array<string, string>
     */
    private function austria(int $year): array
    {
        $easter = self::easterSunday($year);

        return [
            $this->fixed($year, 1, 1) => 'Neujahr',
            $this->fixed($year, 1, 6) => 'Heilige Drei Könige',
            $this->offset($easter, 1) => 'Ostermontag',
            $this->fixed($year, 5, 1) => 'Staatsfeiertag',
            $this->offset($easter, 39) => 'Christi Himmelfahrt',
            $this->offset($easter, 50) => 'Pfingstmontag',
            $this->offset($easter, 60) => 'Fronleichnam',
            $this->fixed($year, 8, 15) => 'Mariä Himmelfahrt',
            $this->fixed($year, 10, 26) => 'Nationalfeiertag',
            $this->fixed($year, 11, 1) => 'Allerheiligen',
            $this->fixed($year, 12, 8) => 'Mariä Empfängnis',
            $this->fixed($year, 12, 25) => 'Christtag',
            $this->fixed($year, 12, 26) => 'Stefanitag',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function switzerland(int $year): array
    {
        $easter = self::easterSunday($year);

        return [
            $this->fixed($year, 1, 1) => 'Neujahr',
            $this->offset($easter, -2) => 'Karfreitag',
            $this->offset($easter, 1) => 'Ostermontag',
            $this->offset($easter, 39) => 'Auffahrt',
            $this->offset($easter, 50) => 'Pfingstmontag',
            $this->fixed($year, 8, 1) => 'Bundesfeier',
            $this->fixed($year, 12, 25) => 'Weihnachten',
            $this->fixed($year, 12, 26) => 'Stephanstag',
        ];
    }

    private function fixed(int $year, int $month, int $day): string
    {
        return \sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private function offset(\DateTimeImmutable $easter, int $days): string
    {
        return $easter->modify(\sprintf('%+d days', $days))->format('Y-m-d');
    }
}
