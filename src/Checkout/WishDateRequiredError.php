<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Checkout;

use Shopware\Core\Checkout\Cart\Error\Error;

/**
 * Wunschliefertermin ist Pflicht, aber keiner gewählt. Sperrt die Bestellung; die Storefront zeigt den
 * Textbaustein checkout.webse-delivery-wish-required.
 */
class WishDateRequiredError extends Error
{
    public const KEY = 'webse-delivery-wish-required';

    public function __construct()
    {
        parent::__construct('Please choose a preferred delivery date.');
    }

    public function getId(): string
    {
        return self::KEY;
    }

    public function getMessageKey(): string
    {
        return self::KEY;
    }

    public function getLevel(): int
    {
        return self::LEVEL_ERROR;
    }

    public function blockOrder(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function getParameters(): array
    {
        return [];
    }
}
