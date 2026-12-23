<?php declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Webse\DeliveryTime\Calculation\DeliveryDateCalculator;
use Webse\DeliveryTime\Calendar\HolidayCalendar;
use Webse\DeliveryTime\Controller\DeliveryInfoController;
use Webse\DeliveryTime\Controller\DeliveryTimeAdminController;
use Webse\DeliveryTime\Entity\HolidayDefinition;
use Webse\DeliveryTime\Entity\TransitDefinition;
use Webse\DeliveryTime\Entity\VacationDefinition;
use Webse\DeliveryTime\Entity\VacationTranslationDefinition;
use Webse\DeliveryTime\Extension\CountryExtension;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Webse\DeliveryTime\Checkout\CartSerializationSubscriber;
use Webse\DeliveryTime\Checkout\DeliveryDateProcessor;
use Webse\DeliveryTime\Checkout\WishDateService;
use Webse\DeliveryTime\Checkout\WishDateSubscriber;
use Webse\DeliveryTime\Checkout\WishDateValidator;
use Webse\DeliveryTime\Pickware\DhlLabelSubscriber;
use Webse\DeliveryTime\Storefront\WishDateExtension;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Webse\DeliveryTime\Service\DeliveryTimeService;
use Webse\DeliveryTime\Storefront\ProductPageSubscriber;
use Webse\DeliveryTime\Storefront\VacationNoticeExtension;
use Webse\DeliveryTime\Service\HolidayService;
use Webse\DeliveryTime\Service\OccasionService;
use Webse\DeliveryTime\Production\OrderPlacedSubscriber;
use Webse\DeliveryTime\Production\ProductionFinishTask;
use Webse\DeliveryTime\Production\ProductionFinishTaskHandler;
use Webse\DeliveryTime\Production\ProductionService;
use Shopware\Core\System\StateMachine\StateMachineRegistry;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services();
    $services->defaults()->autowire(false)->autoconfigure(false)->private();

    // Entitäten
    foreach ([
        VacationDefinition::class => 'webse_delivery_vacation',
        VacationTranslationDefinition::class => 'webse_delivery_vacation_translation',
        TransitDefinition::class => 'webse_delivery_transit',
        HolidayDefinition::class => 'webse_delivery_holiday',
    ] as $class => $entity) {
        $services->set($class)->tag('shopware.entity.definition', ['entity' => $entity]);
    }

    $services->set(CountryExtension::class)->tag('shopware.entity.extension');

    // Rechnen
    $services->set(HolidayCalendar::class);
    $services->set(DeliveryDateCalculator::class);
    $services->set(HolidayService::class)
        ->args([service(Connection::class), service(HolidayCalendar::class)]);
    $services->set(DeliveryTimeService::class)
        ->public()
        ->args([
            service(SystemConfigService::class),
            service(Connection::class),
            service(HolidayService::class),
            service(DeliveryDateCalculator::class),
        ]);

    // Warenkorb: nach DeliveryProcessor (-5000), vor PromotionDeliveryProcessor (-5100)
    $services->set(DeliveryDateProcessor::class)
        ->args([service(DeliveryTimeService::class)])
        ->tag('shopware.cart.processor', ['priority' => -5050]);
    $services->set(CartSerializationSubscriber::class)->tag('kernel.event_subscriber');

    // Wunschliefertermin (Warenkorb, Bestellprüfung, Bestellung) und Pickware-DHL-Wunschtag begrenzen
    $services->set(WishDateService::class)
        ->args([
            service(DeliveryTimeService::class),
            service(SystemConfigService::class),
            service(Connection::class),
            service('request_stack'),
        ]);
    $services->set(WishDateSubscriber::class)
        ->args([service(WishDateService::class), service(CartService::class)])
        ->tag('kernel.event_subscriber');
    // Pickware DHL (optional): Wunschtermin als Wunschtag im Fenster „Versandetikett erstellen“
    $services->set(DhlLabelSubscriber::class)
        ->args([service(Connection::class), service(SystemConfigService::class)])
        ->tag('kernel.event_subscriber');
    $services->set(WishDateValidator::class)
        ->args([service(WishDateService::class), service('request_stack')])
        ->tag('shopware.cart.validator');
    $services->set(WishDateExtension::class)
        ->args([service(WishDateService::class)])
        ->tag('twig.extension');

    // Produktseite
    $services->set(OccasionService::class)
        ->args([service(SystemConfigService::class)]);
    $services->set(ProductPageSubscriber::class)
        ->args([service(DeliveryTimeService::class), service(SystemConfigService::class), service(OccasionService::class)])
        ->tag('kernel.event_subscriber');

    // Urlaubshinweis (Twig-Funktion webse_delivery_vacation)
    $services->set(VacationNoticeExtension::class)
        ->args([service(Connection::class), service(DeliveryTimeService::class)])
        ->tag('twig.extension');

    // Produktseite: Lieferzeitraum und Annahmeschluss frisch nachladen (ohne HTTP-Cache)
    $services->set(DeliveryInfoController::class)
        ->public()
        ->args([service('sales_channel.product.repository'), service(ProductPageSubscriber::class), service(WishDateService::class)])
        ->call('setContainer', [service('service_container')])
        ->tag('controller.service_arguments');

    // Bestellstatus „In Fertigung“: mit dem Zahlungseingang setzen (Ablauf „Automatisch“), stündlich oder beim Versand beenden
    $services->set(ProductionService::class)
        ->public()
        ->args([
            service(DeliveryTimeService::class),
            service(SystemConfigService::class),
            service(StateMachineRegistry::class),
            service('order_delivery.repository'),
            service('order.repository'),
            service(Connection::class),
            service('logger'),
        ]);
    $services->set(OrderPlacedSubscriber::class)
        ->args([service(ProductionService::class)])
        ->tag('kernel.event_subscriber');
    $services->set(ProductionFinishTask::class)->tag('shopware.scheduled.task');
    $services->set(ProductionFinishTaskHandler::class)
        ->args([service('scheduled_task.repository'), service('logger'), service(ProductionService::class)])
        ->tag('messenger.message_handler');

    // Admin-API
    $services->set(DeliveryTimeAdminController::class)
        ->public()
        ->args([
            service(HolidayService::class),
            service(HolidayCalendar::class),
            service(DeliveryTimeService::class),
            service(WishDateService::class),
            service(Connection::class),
            service(SystemConfigService::class),
        ])
        ->call('setContainer', [service('service_container')])
        ->tag('controller.service_arguments');
};
