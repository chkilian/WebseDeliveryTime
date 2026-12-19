<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Calculation;

use Webse\DeliveryTime\Calendar\WorkdayCalendar;

/**
 * Rechnet aus Bearbeitungs- und Transportzeit den frühesten und spätesten Zustelltag.
 *
 * 1. Bestelltag: heute, wenn heute ein Versandtag ist und der Annahmeschluss nicht vorbei ist,
 *    sonst der nächste Versandtag.
 * 2. Versandtag: Bestelltag (bzw. Wiederauffüll- oder Erscheinungstag) plus Bearbeitungszeit in Versandtagen,
 *    bei Produkten in Fertigung stattdessen die Herstellungszeit (der Aufrufer setzt die Bearbeitungszeit auf 0).
 * 3. Zustelltag: Versandtag plus Transportzeit in Zustelltagen des Lieferlands.
 *
 * $now muss bereits in der Zeitzone des Shops sein.
 */
final class DeliveryDateCalculator
{
    public function calculate(DeliveryRequest $request, WorkdayCalendar $shipping, WorkdayCalendar $delivery): DeliveryEstimate
    {
        $now = $request->now;
        $today = $now->setTime(0, 0);

        $cutoff = null;
        $orderDay = $today;
        if ($shipping->isOpen($today)) {
            $cutoffToday = $this->cutoffToday($now, $request->cutoffTime);
            if ($cutoffToday !== null && $now >= $cutoffToday) {
                $orderDay = $shipping->onOrAfter($today->modify('+1 day'));
            } else {
                $cutoff = $cutoffToday;
            }
        } else {
            $orderDay = $shipping->onOrAfter($today);
        }

        $start = $orderDay;
        if ($request->restockDays !== null && $request->restockDays > 0) {
            $start = $shipping->addOpenDays($start, $request->restockDays);
        }
        if ($request->releaseDate !== null && $request->releaseDate->setTime(0, 0) > $start) {
            $start = $shipping->onOrAfter($request->releaseDate->setTime(0, 0));
        }

        $min = max(0, $request->handlingMin);
        $max = max($min, $request->handlingMax);

        $manufacturingMin = max(0, $request->manufacturingMin);
        $manufacturingMax = max($manufacturingMin, $request->manufacturingMax);
        $startEarliest = $manufacturingMin > 0 ? $shipping->addOpenDays($start, $manufacturingMin) : $start;
        $startLatest = $manufacturingMax > 0 ? $shipping->addOpenDays($start, $manufacturingMax) : $start;

        $shippingEarliest = $this->addHandling($shipping, $startEarliest, $min, $request->handlingUnit);
        $shippingLatest = $this->addHandling($shipping, $startLatest, $max, $request->handlingUnit);

        $transitMin = max(0, $request->transitMin);
        $transitMax = max($transitMin, $request->transitMax);

        return new DeliveryEstimate(
            $orderDay,
            $shippingEarliest,
            $shippingLatest,
            $this->addTransit($delivery, $shippingEarliest, $transitMin),
            $this->addTransit($delivery, $shippingLatest, $transitMax),
            $cutoff,
        );
    }

    private function cutoffToday(\DateTimeImmutable $now, ?string $time): ?\DateTimeImmutable
    {
        if ($time === null || !preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $m)) {
            return null;
        }

        return $now->setTime((int) $m[1], (int) $m[2]);
    }

    private function addHandling(WorkdayCalendar $shipping, \DateTimeImmutable $start, int $amount, string $unit): \DateTimeImmutable
    {
        return match ($unit) {
            DeliveryRequest::UNIT_HOUR => $shipping->addOpenDays($start, intdiv($amount, 24)),
            DeliveryRequest::UNIT_WEEK => $shipping->addOpenDays($start, $amount * 5),
            DeliveryRequest::UNIT_MONTH => $shipping->onOrAfter($start->modify(\sprintf('+%d month', $amount))),
            DeliveryRequest::UNIT_YEAR => $shipping->onOrAfter($start->modify(\sprintf('+%d year', $amount))),
            default => $shipping->addOpenDays($start, $amount),
        };
    }

    private function addTransit(WorkdayCalendar $delivery, \DateTimeImmutable $shippingDay, int $days): \DateTimeImmutable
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
}
