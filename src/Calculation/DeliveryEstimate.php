<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Calculation;

final class DeliveryEstimate
{
    /**
     * @param ?\DateTimeImmutable $cutoff Annahmeschluss, bis zu dem die Bestellung noch heute zählt (für den Countdown)
     */
    public function __construct(
        public readonly \DateTimeImmutable $orderDay,
        public readonly \DateTimeImmutable $shippingEarliest,
        public readonly \DateTimeImmutable $shippingLatest,
        public readonly \DateTimeImmutable $deliveryEarliest,
        public readonly \DateTimeImmutable $deliveryLatest,
        public readonly ?\DateTimeImmutable $cutoff,
    ) {
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'orderDay' => $this->orderDay->format('Y-m-d'),
            'shippingEarliest' => $this->shippingEarliest->format('Y-m-d'),
            'shippingLatest' => $this->shippingLatest->format('Y-m-d'),
            'deliveryEarliest' => $this->deliveryEarliest->format('Y-m-d'),
            'deliveryLatest' => $this->deliveryLatest->format('Y-m-d'),
            'cutoff' => $this->cutoff?->format(\DATE_ATOM),
        ];
    }
}
