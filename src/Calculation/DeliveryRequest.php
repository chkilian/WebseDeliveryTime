<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Calculation;

/**
 * Eingaben für eine Terminrechnung. Die Bearbeitungszeit ist die Shopware-Lieferzeit (des
 * Produkts, sonst die Standard-Bearbeitungszeit des Plugins), die Transportzeit die des
 * Lieferlands und der Versandart.
 */
final class DeliveryRequest
{
    public const UNIT_HOUR = 'hour';
    public const UNIT_DAY = 'day';
    public const UNIT_WEEK = 'week';
    public const UNIT_MONTH = 'month';
    public const UNIT_YEAR = 'year';

    /**
     * @param ?string $cutoffTime Annahmeschluss am heutigen Wochentag (HH:MM), null = keiner
     * @param ?int $restockDays Wiederauffüllzeit in Tagen, nur wenn der Bestand nicht reicht
     * @param int $manufacturingMin Herstellungszeit in Versandtagen (Produkt in Fertigung), statt der Bearbeitungszeit (die Shopware-Lieferzeit ist dann 0)
     */
    public function __construct(
        public readonly \DateTimeImmutable $now,
        public readonly int $handlingMin,
        public readonly int $handlingMax,
        public readonly string $handlingUnit = self::UNIT_DAY,
        public readonly int $transitMin = 0,
        public readonly int $transitMax = 0,
        public readonly ?string $cutoffTime = null,
        public readonly ?int $restockDays = null,
        public readonly ?\DateTimeImmutable $releaseDate = null,
        public readonly int $manufacturingMin = 0,
        public readonly int $manufacturingMax = 0,
    ) {
    }
}
