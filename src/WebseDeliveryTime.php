<?php declare(strict_types=1);

namespace Webse\DeliveryTime;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\CustomField\CustomFieldTypes;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Webse\DeliveryTime\Production\ProductionMailInstaller;

class WebseDeliveryTime extends Plugin
{
    public const CONFIG_DOMAIN = 'WebseDeliveryTime.config.';

    public const FIELD_CUSTOM_ACTIVE = 'webse_delivery_custom_active';
    public const FIELD_CUSTOM_TEXT = 'webse_delivery_custom_text';

    /** Produkt in Fertigung: Herstellungszeit kommt in die Rechnung (Einstellung der Plugin-Seite oder je Produkt). */
    public const FIELD_MANUFACTURING = 'webse_delivery_manufacturing';
    public const FIELD_MANUFACTURING_MIN = 'webse_delivery_manufacturing_min';
    public const FIELD_MANUFACTURING_MAX = 'webse_delivery_manufacturing_max';

    /**
     * Zusatzfeld der Versandart (ohne eigenes Feld-Set, der Schalter sitzt an der Lieferzeit):
     * true = Shopware-Lieferzeit der Versandart statt Bearbeitungszeit + Transportzeit.
     */
    public const FIELD_SHIPPING_USE_SHOPWARE = 'webse_delivery_use_shopware';

    /** Wunschliefertermin an der Bestellung, dasselbe Feld wie im CheckoutEnhancer. */
    public const FIELD_WISH_DATE = 'webse_delivery_date';

    private const CUSTOM_FIELD_SET = 'webse_delivery_time';

    private const TABLES = [
        'webse_delivery_vacation_translation',
        'webse_delivery_vacation',
        'webse_delivery_transit',
        'webse_delivery_holiday',
    ];

    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        $this->upsertCustomFields($installContext->getContext());
        $this->defaultWarehouseCountry();
        $this->mailInstaller()->install($installContext->getContext());
    }

    public function update(UpdateContext $updateContext): void
    {
        parent::update($updateContext);
        $this->upsertCustomFields($updateContext->getContext());
        $this->defaultWarehouseCountry();
        $this->mailInstaller()->install($updateContext->getContext());
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        $this->mailInstaller()->uninstall($uninstallContext->getContext());

        $connection = $this->container->get(Connection::class);
        \assert($connection instanceof Connection);

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }

        $connection->executeStatement(
            'DELETE FROM `custom_field_set` WHERE `name` = :name',
            ['name' => self::CUSTOM_FIELD_SET],
        );
        $connection->executeStatement(
            'DELETE FROM `system_config` WHERE `configuration_key` LIKE :prefix',
            ['prefix' => self::CONFIG_DOMAIN . '%'],
        );
    }

    /**
     * Kundenmail und Flow zum Bestellstatus „In Fertigung“. Im Lifecycle stehen die Plugin-Services
     * noch nicht im Container, daher hier von Hand gebaut.
     */
    private function mailInstaller(): ProductionMailInstaller
    {
        $repository = function (string $id): EntityRepository {
            $service = $this->container->get($id);
            \assert($service instanceof EntityRepository);

            return $service;
        };
        $connection = $this->container->get(Connection::class);
        \assert($connection instanceof Connection);

        return new ProductionMailInstaller(
            $connection,
            $repository('mail_template_type.repository'),
            $repository('mail_template.repository'),
            $repository('flow.repository'),
        );
    }

    /**
     * Land des Versandlagers vorbelegen (Deutschland), damit Feiertage ab der Installation greifen.
     * Ein schon gesetzter Wert bleibt.
     */
    private function defaultWarehouseCountry(): void
    {
        $config = $this->container->get(SystemConfigService::class);
        \assert($config instanceof SystemConfigService);
        $key = self::CONFIG_DOMAIN . 'warehouseCountryId';
        if ($config->get($key)) {
            return;
        }

        $connection = $this->container->get(Connection::class);
        \assert($connection instanceof Connection);
        $id = $connection->fetchOne("SELECT LOWER(HEX(`id`)) FROM `country` WHERE `iso` = 'DE' LIMIT 1");
        if (\is_string($id) && $id !== '') {
            $config->set($key, $id);
        }
    }

    /**
     * Zusatzfelder am Produkt: „Individuelle Lieferzeit“ (Checkbox) und der Text dazu (je Sprache).
     * Feste IDs, damit Installation und Update dieselben Datensätze schreiben.
     */
    private function upsertCustomFields(Context $context): void
    {
        $repository = $this->container->get('custom_field_set.repository');
        \assert($repository instanceof EntityRepository);

        $setId = Uuid::fromStringToHex('webse-delivery-time.set');

        $repository->upsert([[
            'id' => $setId,
            'name' => self::CUSTOM_FIELD_SET,
            'config' => [
                'label' => ['de-DE' => 'Lieferzeit & Urlaub', 'en-GB' => 'Delivery time & vacation'],
                'translated' => true,
            ],
            'relations' => [[
                'id' => Uuid::fromStringToHex('webse-delivery-time.set.product'),
                'entityName' => 'product',
            ]],
            'customFields' => [
                [
                    'id' => Uuid::fromStringToHex('webse-delivery-time.field.active'),
                    'name' => self::FIELD_CUSTOM_ACTIVE,
                    'type' => CustomFieldTypes::BOOL,
                    'config' => [
                        'type' => 'switch',
                        'componentName' => 'sw-field',
                        'customFieldType' => 'switch',
                        'customFieldPosition' => 1,
                        'label' => ['de-DE' => 'Individuelle Lieferzeit', 'en-GB' => 'Individual delivery time'],
                    ],
                ],
                [
                    'id' => Uuid::fromStringToHex('webse-delivery-time.field.text'),
                    'name' => self::FIELD_CUSTOM_TEXT,
                    'type' => CustomFieldTypes::TEXT,
                    'config' => [
                        'type' => 'text',
                        'componentName' => 'sw-field',
                        'customFieldType' => 'text',
                        'customFieldPosition' => 2,
                        'label' => ['de-DE' => 'Text der individuellen Lieferzeit', 'en-GB' => 'Individual delivery time text'],
                    ],
                ],
                [
                    'id' => Uuid::fromStringToHex('webse-delivery-time.field.manufacturing'),
                    'name' => self::FIELD_MANUFACTURING,
                    'type' => CustomFieldTypes::BOOL,
                    'config' => [
                        'type' => 'switch',
                        'componentName' => 'sw-field',
                        'customFieldType' => 'switch',
                        'customFieldPosition' => 3,
                        'label' => ['de-DE' => 'Produkt in Fertigung', 'en-GB' => 'Made to order'],
                    ],
                ],
                [
                    'id' => Uuid::fromStringToHex('webse-delivery-time.field.manufacturing_min'),
                    'name' => self::FIELD_MANUFACTURING_MIN,
                    'type' => CustomFieldTypes::INT,
                    'config' => [
                        'type' => 'number',
                        'numberType' => 'int',
                        'componentName' => 'sw-field',
                        'customFieldType' => 'number',
                        'customFieldPosition' => 4,
                        'label' => ['de-DE' => 'Herstellungszeit von (Werktage)', 'en-GB' => 'Manufacturing time from (working days)'],
                    ],
                ],
                [
                    'id' => Uuid::fromStringToHex('webse-delivery-time.field.manufacturing_max'),
                    'name' => self::FIELD_MANUFACTURING_MAX,
                    'type' => CustomFieldTypes::INT,
                    'config' => [
                        'type' => 'number',
                        'numberType' => 'int',
                        'componentName' => 'sw-field',
                        'customFieldType' => 'number',
                        'customFieldPosition' => 5,
                        'label' => ['de-DE' => 'Herstellungszeit bis (Werktage)', 'en-GB' => 'Manufacturing time to (working days)'],
                    ],
                ],
            ],
        ]], $context);
    }
}
