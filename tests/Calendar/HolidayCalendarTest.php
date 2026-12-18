<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Tests\Calendar;

use PHPUnit\Framework\TestCase;
use Webse\DeliveryTime\Calendar\HolidayCalendar;

class HolidayCalendarTest extends TestCase
{
    public function testEasterSunday(): void
    {
        $expected = [2024 => '2024-03-31', 2025 => '2025-04-20', 2026 => '2026-04-05', 2027 => '2027-03-28', 2030 => '2030-04-21'];
        foreach ($expected as $year => $date) {
            static::assertSame($date, HolidayCalendar::easterSunday($year)->format('Y-m-d'), (string) $year);
        }
    }

    public function testGermanyNationwide2026(): void
    {
        $days = (new HolidayCalendar())->holidays('DE', null, 2026);

        static::assertSame([
            '2026-01-01', '2026-04-03', '2026-04-06', '2026-05-01', '2026-05-14',
            '2026-05-25', '2026-10-03', '2026-12-25', '2026-12-26',
        ], array_keys($days));
    }

    public function testBavaria2026(): void
    {
        $days = (new HolidayCalendar())->holidays('DE', 'DE-BY', 2026);

        static::assertSame('Heilige Drei Könige', $days['2026-01-06']);
        static::assertSame('Fronleichnam', $days['2026-06-04']);
        static::assertSame('Allerheiligen', $days['2026-11-01']);
        static::assertArrayNotHasKey('2026-10-31', $days);
        static::assertCount(12, $days);
    }

    public function testSaxonyRepentanceDay(): void
    {
        $calendar = new HolidayCalendar();

        static::assertSame('Buß- und Bettag', $calendar->holidays('DE', 'DE-SN', 2026)['2026-11-18']);
        static::assertSame('Buß- und Bettag', $calendar->holidays('DE', 'DE-SN', 2027)['2027-11-17']);
    }

    public function testStateSpecificDays(): void
    {
        $calendar = new HolidayCalendar();

        static::assertArrayHasKey('2026-03-08', $calendar->holidays('DE', 'DE-BE', 2026));
        static::assertArrayHasKey('2026-09-20', $calendar->holidays('DE', 'DE-TH', 2026));
        static::assertArrayHasKey('2026-10-31', $calendar->holidays('DE', 'DE-NI', 2026));
        static::assertArrayHasKey('2026-08-15', $calendar->holidays('DE', 'DE-SL', 2026));
        static::assertArrayNotHasKey('2026-08-15', $calendar->holidays('DE', 'DE-BY', 2026));
    }

    public function testAustriaAndSwitzerland(): void
    {
        $calendar = new HolidayCalendar();

        static::assertCount(13, $calendar->holidays('AT', null, 2026));
        static::assertArrayHasKey('2026-12-08', $calendar->holidays('AT', null, 2026));
        static::assertArrayHasKey('2026-08-01', $calendar->holidays('CH', null, 2026));
        static::assertSame([], $calendar->holidays('FR', null, 2026));
    }
}
