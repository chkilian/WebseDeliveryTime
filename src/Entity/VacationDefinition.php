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
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;

/**
 * Ein Urlaub. Ohne Verkaufskanal gilt er für alle Verkaufskanäle.
 */
class VacationDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'webse_delivery_vacation';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function getDefaults(): array
    {
        return ['active' => true];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            new FkField('sales_channel_id', 'salesChannelId', SalesChannelDefinition::class),
            new BoolField('active', 'active'),
            (new DateField('date_from', 'dateFrom'))->addFlags(new Required()),
            (new DateField('date_to', 'dateTo'))->addFlags(new Required()),
            new DateField('last_shipping_date', 'lastShippingDate'),
            new DateField('notice_from', 'noticeFrom'),
            new TranslatedField('name'),
            new TranslatedField('noticeText'),
            new TranslatedField('productNote'),
            new TranslationsAssociationField(VacationTranslationDefinition::class, 'webse_delivery_vacation_id'),
            new ManyToOneAssociationField('salesChannel', 'sales_channel_id', SalesChannelDefinition::class, 'id', false),
        ]);
    }
}
