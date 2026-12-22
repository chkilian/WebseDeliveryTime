<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Storefront;

use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Webse\DeliveryTime\Checkout\WishDateService;

/**
 * Twig-Funktion webse_delivery_wish(cart, context): wählbare Wunschtermine für Warenkorb und
 * Bestellprüfung, siehe WishDateService::view().
 */
class WishDateExtension extends AbstractExtension
{
    public function __construct(private readonly WishDateService $wishDates)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('webse_delivery_wish', $this->wish(...)),
        ];
    }

    /**
     * @return ?array<string, mixed>
     */
    public function wish(mixed $cart, mixed $context): ?array
    {
        if (!$cart instanceof Cart || !$context instanceof SalesChannelContext) {
            return null;
        }

        return $this->wishDates->view($cart, $context);
    }
}
