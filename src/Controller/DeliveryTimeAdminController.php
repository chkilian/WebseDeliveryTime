<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Controller;

use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Webse\DeliveryTime\Calendar\HolidayCalendar;
use Webse\DeliveryTime\Service\HolidayService;

/**
 * Admin-API für die Seite „Lieferzeit & Urlaub“.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class DeliveryTimeAdminController extends AbstractController
{
    public function __construct(
        private readonly HolidayService $holidayService,
        private readonly HolidayCalendar $holidayCalendar,
    ) {
    }

    /**
     * Feiertage eines Landes und Jahres für die Vorschau im Tab „Feiertage“.
     */
    #[Route(path: '/api/_action/webse-delivery-time/holidays', name: 'api.action.webse-delivery-time.holidays', defaults: [PlatformRequest::ATTRIBUTE_ACL => ['system_config:read']], methods: ['GET'])]
    public function holidays(Request $request): JsonResponse
    {
        $countryId = (string) $request->query->get('countryId', '');
        $stateId = $request->query->get('stateId');
        $year = (int) $request->query->get('year', date('Y'));

        if (!Uuid::isValid($countryId) || $year < 2000 || $year > 2100) {
            return new JsonResponse(['errors' => [['detail' => 'countryId oder year ungültig']]], 400);
        }

        return new JsonResponse([
            'supported' => $this->supported($countryId),
            'holidays' => $this->holidayService->listForYear($countryId, \is_string($stateId) && $stateId !== '' ? $stateId : null, $year),
        ]);
    }

    private function supported(string $countryId): bool
    {
        $iso = $this->holidayService->countryIso($countryId);

        return $iso !== null && $this->holidayCalendar->supports($iso);
    }
}
