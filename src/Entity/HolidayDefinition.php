<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Entity;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\Country\Aggregate\CountryState\CountryStateDefinition;
use Shopware\Core\System\Country\CountryDefinition;

/**
 * Eigener Feiertag (zusätzlich zu den gerechneten) oder, mit „excluded“, ein gerechneter
 * Feiertag, der nicht gelten soll. Ohne Bundesland gilt er im ganzen Land.
 */
class HolidayDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'webse_delivery_holiday';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function getDefaults(): array
    {
        return ['recurring' => false, 'excluded' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('country_id', 'countryId', CountryDefinition::class))->addFlags(new Required()),
            new FkField('country_state_id', 'countryStateId', CountryStateDefinition::class),
            (new DateField('date', 'date'))->addFlags(new Required()),
            (new StringField('name', 'name'))->addFlags(new Required()),
            new BoolField('recurring', 'recurring'),
            new BoolField('excluded', 'excluded'),
            new ManyToOneAssociationField('country', 'country_id', CountryDefinition::class, 'id', false),
            new ManyToOneAssociationField('countryState', 'country_state_id', CountryStateDefinition::class, 'id', false),
        ]);
    }
}
