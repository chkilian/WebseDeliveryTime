<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Calculation;

use Webse\DeliveryTime\WebseDeliveryTime;

/**
 * Was die Terminrechnung über eine Lieferung wissen muss, unabhängig vom Warenkorb.
 * Zeiten als [min, max, Einheit] wie die Shopware-Lieferzeit, null = nicht gesetzt.
 */
final class DeliveryInput
{
    /**
     * @param ?array{0: int, 1: int, 2: string} $productTime Shopware-Lieferzeit des Produkts (= Bearbeitungszeit)
     * @param ?array{0: int, 1: int, 2: string} $shippingMethodTime Shopware-Lieferzeit der Versandart
     * @param ?array{0: ?int, 1: ?int} $manufacturing Produkt in Fertigung: eigene Herstellungszeit in Werktagen,
     *                                                 null-Werte = Einstellung der Plugin-Seite; null = nicht in Fertigung
     */
    public function __construct(
        public readonly ?string $shippingMethodId,
        public readonly ?string $countryId,
        public readonly ?string $countryStateId,
        public readonly ?array $productTime = null,
        public readonly ?array $shippingMethodTime = null,
        public readonly bool $useShippingMethodTime = false,
        public readonly ?int $restockDays = null,
        public readonly ?\DateTimeImmutable $releaseDate = null,
        public readonly ?array $manufacturing = null,
    ) {
    }

    /**
     * Herstellungszeit aus den Zusatzfeldern des Produkts; null, wenn das Produkt nicht in Fertigung ist.
     *
     * @param array<string, mixed> $customFields
     *
     * @return ?array{0: ?int, 1: ?int}
     */
    public static function manufacturingFrom(array $customFields): ?array
    {
        if (empty($customFields[WebseDeliveryTime::FIELD_MANUFACTURING])) {
            return null;
        }
        // 0 oder leer = Standard der Plugin-Seite (das Zahlenfeld im Admin speichert geleert 0).
        $int = static fn (mixed $value): ?int => is_numeric($value) && (int) $value > 0 ? (int) $value : null;

        return [$int($customFields[WebseDeliveryTime::FIELD_MANUFACTURING_MIN] ?? null), $int($customFields[WebseDeliveryTime::FIELD_MANUFACTURING_MAX] ?? null)];
    }
}
