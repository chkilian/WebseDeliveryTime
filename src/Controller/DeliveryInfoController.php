<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Controller;

use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Framework\Routing\StorefrontRouteScope;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Webse\DeliveryTime\Checkout\WishDateService;
use Webse\DeliveryTime\Storefront\ProductPageSubscriber;

/**
 * Lieferzeitraum und Annahmeschluss der Produktseite, frisch berechnet (ohne HTTP-Cache). Die Produktseite
 * lädt diese Zeilen nach, damit eine zwischengespeicherte Seite keine abgelaufene Uhrzeit zeigt.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [StorefrontRouteScope::ID]])]
class DeliveryInfoController extends StorefrontController
{
    /**
     * @param SalesChannelRepository<\Shopware\Core\Content\Product\SalesChannel\SalesChannelProductCollection> $productRepository
     */
    public function __construct(
        private readonly SalesChannelRepository $productRepository,
        private readonly ProductPageSubscriber $estimator,
        private readonly WishDateService $wishDates,
    ) {
    }

    /**
     * Wunschliefertermin merken (Warenkorb und Bestellprüfung). Leer = kein Wunschtermin. Ob der Tag
     * noch möglich ist, prüft der Bestellabschluss.
     */
    #[Route(
        path: '/webse-delivery/wish-date',
        name: 'frontend.webse-delivery.wish-date',
        defaults: ['XmlHttpRequest' => true, '_httpCache' => false],
        methods: ['POST'],
    )]
    public function wishDate(Request $request, SalesChannelContext $context): Response
    {
        $value = $request->request->get('date');
        if (!\is_string($value) || $value === '') {
            $data = json_decode($request->getContent(), true);
            $value = \is_array($data) && \is_string($data['date'] ?? null) ? $data['date'] : '';
        }
        $this->wishDates->store(WishDateService::isDate($value) ? $value : null);

        $response = new Response('', Response::HTTP_NO_CONTENT);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    #[Route(
        path: '/webse-delivery/product/{productId}',
        name: 'frontend.webse-delivery.product',
        defaults: ['XmlHttpRequest' => true, '_httpCache' => false],
        methods: ['GET'],
    )]
    public function product(string $productId, Request $request, SalesChannelContext $context): Response
    {
        if (!Uuid::isValid($productId)) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $criteria = (new Criteria([$productId]))->addAssociation('deliveryTime');
        $product = $this->productRepository->search($criteria, $context)->first();
        if (!$product instanceof SalesChannelProductEntity) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $estimate = $this->estimator->estimate($product, $context);
        if ($estimate === null) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $variant = $request->query->get('variant') === 'restock' ? 'restock' : 'available';

        $response = $this->renderStorefront('@WebseDeliveryTime/storefront/component/webse-delivery-live.html.twig', [
            'estimate' => $estimate,
            'variant' => $variant,
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
