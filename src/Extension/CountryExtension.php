<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Extension;

use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\Country\CountryDefinition;
use Webse\DeliveryTime\Entity\TransitDefinition;

/**
 * Transportzeiten am Land, damit die Länderseite sie mit dem Land laden und speichern kann.
 */
class CountryExtension extends EntityExtension
{
    public function getEntityName(): string
    {
        return CountryDefinition::ENTITY_NAME;
    }

    public function extendFields(FieldCollection $collection): void
    {
        $collection->add(
            (new OneToManyAssociationField('webseDeliveryTransits', TransitDefinition::class, 'country_id'))
                ->addFlags(new ApiAware(AdminApiSource::class), new CascadeDelete()),
        );
    }
}
