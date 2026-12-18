<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Transportzeit je Versandart: Tage und Samstagszustellung einzeln überschreibbar.
 * NULL bedeutet: Wert aus dem Standard des Landes (Eintrag ohne Versandart).
 */
class Migration1797552100TransitOptionalValues extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797552100;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            ALTER TABLE `webse_delivery_transit`
                MODIFY `min_days` INT NULL DEFAULT NULL,
                MODIFY `max_days` INT NULL DEFAULT NULL,
                MODIFY `saturday_delivery` TINYINT(1) NULL DEFAULT NULL
        ');
    }
}
