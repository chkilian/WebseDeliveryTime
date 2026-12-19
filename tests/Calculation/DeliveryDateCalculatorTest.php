<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Tests\Calculation;

use PHPUnit\Framework\TestCase;
use Webse\DeliveryTime\Calculation\DeliveryDateCalculator;
use Webse\DeliveryTime\Calculation\DeliveryRequest;
use Webse\DeliveryTime\Calendar\HolidayCalendar;
use Webse\DeliveryTime\Calendar\WorkdayCalendar;

/**
 * Beispiele aus dem Konzept: Urlaub 23.–28.12.2026, Lager in Bayern, Annahmeschluss 14:00,
 * Bearbeitungszeit 1–2 Tage.
 */
class DeliveryDateCalculatorTest extends TestCase
{
    private const TZ = 'Europe/Berlin';

    public function testOrderBeforeCutoffToGermany(): void
    {
        $estimate = $this->calculate('2026-12-18 10:00', 'DE', 1, 2);

        static::assertSame('2026-12-18', $estimate->orderDay->format('Y-m-d'));
        static::assertSame('2026-12-21', $estimate->shippingEarliest->format('Y-m-d'));
        static::assertSame('2026-12-22', $estimate->shippingLatest->format('Y-m-d'));
        static::assertSame('2026-12-22', $estimate->deliveryEarliest->format('Y-m-d'));
        static::assertSame('2026-12-24', $estimate->deliveryLatest->format('Y-m-d'));
        static::assertSame('2026-12-18T14:00:00+01:00', $estimate->cutoff?->format(\DATE_ATOM));
    }

    public function testOrderAfterCutoffSkipsVacationAndNewYear(): void
    {
        $estimate = $this->calculate('2026-12-21 15:00', 'DE', 1, 2);

        static::assertSame('2026-12-22', $estimate->orderDay->format('Y-m-d'));
        static::assertSame('2026-12-29', $estimate->shippingEarliest->format('Y-m-d'));
        static::assertSame('2026-12-30', $estimate->shippingLatest->format('Y-m-d'));
        static::assertSame('2026-12-30', $estimate->deliveryEarliest->format('Y-m-d'));
        static::assertSame('2027-01-04', $estimate->deliveryLatest->format('Y-m-d'));
        static::assertNull($estimate->cutoff);
    }

    public function testAustriaWithLongerTransit(): void
    {
        $estimate = $this->calculate('2026-12-22 10:00', 'AT', 2, 3);

        static::assertSame('2026-12-29', $estimate->shippingEarliest->format('Y-m-d'));
        static::assertSame('2026-12-31', $estimate->deliveryEarliest->format('Y-m-d'));
        static::assertSame('2027-01-05', $estimate->deliveryLatest->format('Y-m-d'));
    }

    public function testCutoffExactlyReachedCountsForNextDay(): void
    {
        $estimate = $this->calculate('2026-12-18 14:00', 'DE', 1, 2);

        static::assertSame('2026-12-21', $estimate->orderDay->format('Y-m-d'));
    }

    public function testWeekendOrderStartsMonday(): void
    {
        $estimate = $this->calculate('2026-12-19 09:00', 'DE', 1, 2);

        static::assertSame('2026-12-21', $estimate->orderDay->format('Y-m-d'));
        static::assertSame('2026-12-22', $estimate->shippingEarliest->format('Y-m-d'));
    }

    public function testRestockTimeAndWeeks(): void
    {
        $restock = $this->calculate('2026-12-14 10:00', 'DE', 1, 2, restockDays: 3);
        static::assertSame('2026-12-18', $restock->shippingEarliest->format('Y-m-d'));

        $weeks = $this->calculate('2026-12-14 10:00', 'DE', 1, 2, unit: DeliveryRequest::UNIT_WEEK);
        static::assertSame('2026-12-21', $weeks->shippingEarliest->format('Y-m-d'));
        // 10 Versandtage: Urlaub 23.–28.12. und Neujahr fallen heraus
        static::assertSame('2027-01-04', $weeks->shippingLatest->format('Y-m-d'));
    }

    public function testSaturdayDelivery(): void
    {
        $shipping = new WorkdayCalendar([1, 2, 3, 4, 5]);
        $delivery = new WorkdayCalendar([1, 2, 3, 4, 5, 6]);
        $request = new DeliveryRequest(new \DateTimeImmutable('2026-12-03 10:00', new \DateTimeZone(self::TZ)), 1, 1, transitMin: 1, transitMax: 1, cutoffTime: '14:00');

        $estimate = (new DeliveryDateCalculator())->calculate($request, $shipping, $delivery);

        static::assertSame('2026-12-04', $estimate->shippingEarliest->format('Y-m-d'));
        static::assertSame('2026-12-05', $estimate->deliveryEarliest->format('Y-m-d'));
    }

    public function testManufacturingReplacesHandlingTime(): void
    {
        $holidays = new HolidayCalendar();
        $shipping = new WorkdayCalendar([1, 2, 3, 4, 5], array_keys($holidays->holidays('DE', 'DE-BY', 2027)));
        $delivery = new WorkdayCalendar([1, 2, 3, 4, 5], array_keys($holidays->holidays('DE', null, 2027)));

        // Produkt in Fertigung: Bearbeitungszeit 0, Herstellungszeit 5–10 Versandtage, Transport 1–2.
        $request = new DeliveryRequest(
            new \DateTimeImmutable('2027-01-11 10:00', new \DateTimeZone(self::TZ)),
            0,
            0,
            DeliveryRequest::UNIT_DAY,
            1,
            2,
            '14:00',
            null,
            null,
            5,
            10,
        );
        $estimate = (new DeliveryDateCalculator())->calculate($request, $shipping, $delivery);

        static::assertSame('2027-01-18', $estimate->shippingEarliest->format('Y-m-d'));
        static::assertSame('2027-01-25', $estimate->shippingLatest->format('Y-m-d'));
        static::assertSame('2027-01-19', $estimate->deliveryEarliest->format('Y-m-d'));
        static::assertSame('2027-01-27', $estimate->deliveryLatest->format('Y-m-d'));
    }

    private function calculate(
        string $now,
        string $country,
        int $transitMin,
        int $transitMax,
        ?int $restockDays = null,
        string $unit = DeliveryRequest::UNIT_DAY,
    ): \Webse\DeliveryTime\Calculation\DeliveryEstimate {
        $holidays = new HolidayCalendar();
        $warehouse = array_keys($holidays->holidays('DE', 'DE-BY', 2026) + $holidays->holidays('DE', 'DE-BY', 2027));
        $destination = array_keys($holidays->holidays($country, null, 2026) + $holidays->holidays($country, null, 2027));

        $shipping = new WorkdayCalendar([1, 2, 3, 4, 5], $warehouse, [['2026-12-23', '2026-12-28']]);
        $delivery = new WorkdayCalendar([1, 2, 3, 4, 5], $destination);

        $request = new DeliveryRequest(
            new \DateTimeImmutable($now, new \DateTimeZone(self::TZ)),
            1,
            2,
            $unit,
            $transitMin,
            $transitMax,
            '14:00',
            $restockDays,
        );

        return (new DeliveryDateCalculator())->calculate($request, $shipping, $delivery);
    }
}
