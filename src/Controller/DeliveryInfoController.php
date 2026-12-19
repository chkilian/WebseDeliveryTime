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
    ) {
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
