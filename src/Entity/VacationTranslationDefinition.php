<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Entity;

use Shopware\Core\Framework\DataAbstractionLayer\EntityTranslationDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class VacationTranslationDefinition extends EntityTranslationDefinition
{
    public const ENTITY_NAME = 'webse_delivery_vacation_translation';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function getParentDefinitionClass(): string
    {
        return VacationDefinition::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            new StringField('name', 'name'),
            new LongTextField('notice_text', 'noticeText'),
            new LongTextField('product_note', 'productNote'),
        ]);
    }
}
