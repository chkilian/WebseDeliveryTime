<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Calculation;

/**
 * Was die Terminrechnung über eine Lieferung wissen muss, unabhängig vom Warenkorb.
 * Zeiten als [min, max, Einheit] wie die Shopware-Lieferzeit, null = nicht gesetzt.
 */
final class DeliveryInput
{
    /**
     * @param ?array{0: int, 1: int, 2: string} $productTime Shopware-Lieferzeit des Produkts (= Bearbeitungszeit)
     * @param ?array{0: int, 1: int, 2: string} $shippingMethodTime Shopware-Lieferzeit der Versandart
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
    ) {
    }
}
