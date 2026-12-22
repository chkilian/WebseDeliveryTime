<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Checkout;

use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartValidatorInterface;
use Shopware\Core\Checkout\Cart\Error\ErrorCollection;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Pflicht-Wunschtermin: Erst beim Absenden der Bestellung prüfen, sonst stünde der Fehler schon im
 * Warenkorb, bevor der Kunde wählen konnte. Die Bestellprüfung markiert das Feld zusätzlich als Pflicht.
 */
class WishDateValidator implements CartValidatorInterface
{
    private const ORDER_ROUTE = 'frontend.checkout.finish.order';

    public function __construct(
        private readonly WishDateService $wishDates,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function validate(Cart $cart, ErrorCollection $errors, SalesChannelContext $context): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || $request->attributes->get('_route') !== self::ORDER_ROUTE) {
            return;
        }
        if (!$this->wishDates->required($context) || $cart->getLineItems()->count() === 0) {
            return;
        }

        $view = $this->wishDates->view($cart, $context);
        if ($view === null || !$view['required']) {
            return;
        }
        if ($this->wishDates->resolve($cart, $context) === null) {
            $errors->add(new WishDateRequiredError());
        }
    }
}
