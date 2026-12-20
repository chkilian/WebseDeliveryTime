<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Service;

use Shopware\Core\System\SystemConfig\SystemConfigService;
use Webse\DeliveryTime\Calendar\HolidayCalendar;
use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Anlässe für den Hinweis „Kommt 4 Tage vor Weihnachten an“ (Christian 19.12.2026): Liste in den
 * Einstellungen (Tab Anzeige), feste Tage (TT.MM.) oder bewegliche (Ostern, Muttertag), eigene ergänzbar.
 * Gezeigt wird der nächste aktive Anlass nach dem spätesten Liefertag, wenn er höchstens
 * „occasionWindow“ Tage danach liegt. Kommt die Lieferung erst am Anlass selbst, kein Hinweis.
 */
class OccasionService
{
    public const RULE_FIXED = 'fixed';
    public const RULE_EASTER = 'easter';
    public const RULE_MOTHERS_DAY = 'mothersDay';

    /**
     * Standardliste, solange in den Einstellungen nichts gespeichert ist. Nach der Installation ist alles aus,
     * der Shopbetreiber schaltet den Hinweis und die gewünschten Anlässe selbst ein (Christian 20.12.2026). Namen der festen Anlässe
     * kommen aus den Textbausteinen webseDeliveryTime.occasion.<key> (mit Artikel, z. B. „dem Muttertag“).
     */
    public const DEFAULTS = [
        ['key' => 'valentine', 'rule' => self::RULE_FIXED, 'date' => '14.02.', 'active' => false],
        ['key' => 'easter', 'rule' => self::RULE_EASTER, 'active' => false],
        ['key' => 'mothersDay', 'rule' => self::RULE_MOTHERS_DAY, 'active' => false],
        ['key' => 'nicholas', 'rule' => self::RULE_FIXED, 'date' => '06.12.', 'active' => false],
        ['key' => 'christmas', 'rule' => self::RULE_FIXED, 'date' => '24.12.', 'active' => false],
    ];

    public function __construct(private readonly SystemConfigService $config)
    {
    }

    /**
     * @return ?array{key: ?string, name: string, days: int, date: string}
     */
    public function next(?string $salesChannelId, \DateTimeImmutable $latestDelivery): ?array
    {
        if ($this->config->get(WebseDeliveryTime::CONFIG_DOMAIN . 'showOccasions', $salesChannelId) !== true) {
            return null;
        }
        $window = (int) ($this->config->get(WebseDeliveryTime::CONFIG_DOMAIN . 'occasionWindow', $salesChannelId) ?: 21);
        $occasions = $this->config->get(WebseDeliveryTime::CONFIG_DOMAIN . 'occasions', $salesChannelId);
        if (!\is_array($occasions)) {
            $occasions = self::DEFAULTS;
        }

        $latest = $latestDelivery->setTime(0, 0);
        $best = null;
        foreach ($occasions as $occasion) {
            if (!\is_array($occasion) || empty($occasion['active'])) {
                continue;
            }
            foreach ([(int) $latest->format('Y'), (int) $latest->format('Y') + 1] as $year) {
                $date = $this->dateIn($occasion, $year, $latest->getTimezone());
                if ($date === null || $date <= $latest) {
                    continue;
                }
                $days = (int) $latest->diff($date)->days;
                if ($days <= $window && ($best === null || $days < $best['days'])) {
                    $best = [
                        'key' => isset($occasion['key']) && \is_string($occasion['key']) && $occasion['key'] !== '' ? $occasion['key'] : null,
                        'name' => (string) ($occasion['name'] ?? ''),
                        'days' => $days,
                        'date' => $date->format('Y-m-d'),
                    ];
                }
                break;
            }
        }

        if ($best !== null && $best['key'] === null && trim($best['name']) === '') {
            return null;
        }

        return $best;
    }

    /**
     * @param array<string, mixed> $occasion
     */
    private function dateIn(array $occasion, int $year, \DateTimeZone $timezone): ?\DateTimeImmutable
    {
        $rule = $occasion['rule'] ?? self::RULE_FIXED;
        if ($rule === self::RULE_EASTER) {
            return new \DateTimeImmutable(HolidayCalendar::easterSunday($year)->format('Y-m-d'), $timezone);
        }
        if ($rule === self::RULE_MOTHERS_DAY) {
            // Zweiter Sonntag im Mai (Deutschland, Österreich, Schweiz)
            return (new \DateTimeImmutable($year . '-05-01', $timezone))->modify('second sunday of may ' . $year);
        }
        if (!preg_match('/^\s*(\d{1,2})\.(\d{1,2})\.?\s*$/', (string) ($occasion['date'] ?? ''), $match)) {
            return null;
        }
        if (!checkdate((int) $match[2], (int) $match[1], $year)) {
            return null;
        }

        return new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $match[2], $match[1]), $timezone);
    }
}
