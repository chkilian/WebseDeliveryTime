<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Entity;

use Shopware\Core\Checkout\Shipping\ShippingMethodDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\Country\CountryDefinition;

/**
 * Transportzeit in Zustelltagen in ein Land. Ohne Versandart gilt sie für alle Versandarten,
 * ein Eintrag mit Versandart weicht davon ab.
 */
class TransitDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'webse_delivery_transit';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function getDefaults(): array
    {
        return ['minDays' => 1, 'maxDays' => 2, 'saturdayDelivery' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('country_id', 'countryId', CountryDefinition::class))->addFlags(new Required()),
            new FkField('shipping_method_id', 'shippingMethodId', ShippingMethodDefinition::class),
            (new IntField('min_days', 'minDays', 0, 365))->addFlags(new Required()),
            (new IntField('max_days', 'maxDays', 0, 365))->addFlags(new Required()),
            new BoolField('saturday_delivery', 'saturdayDelivery'),
            new ManyToOneAssociationField('country', 'country_id', CountryDefinition::class, 'id', false),
            new ManyToOneAssociationField('shippingMethod', 'shipping_method_id', ShippingMethodDefinition::class, 'id', false),
        ]);
    }
}
