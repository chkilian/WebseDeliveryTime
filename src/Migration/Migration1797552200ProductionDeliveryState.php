<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Migration\Traits\StateMachineMigration;
use Shopware\Core\Migration\Traits\StateMachineMigrationImporter;
use Webse\DeliveryTime\Production\ProductionState;

/**
 * Lieferstatus „In Fertigung“ für Bestellungen mit Produkten in Fertigung (Christian 19.12.2026).
 * Offen → In Fertigung → (Fertigung abgeschlossen) Offen, außerdem Versendet und Storniert.
 * „ship“ und „cancel“ heißen wie bei Shopware, damit Versand-Plugins sie auch aus „In Fertigung“ auslösen.
 */
class Migration1797552200ProductionDeliveryState extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797552200;
    }

    public function update(Connection $connection): void
    {
        $importer = new StateMachineMigrationImporter($connection);
        $importer->importStateMachine(new StateMachineMigration(
            OrderDeliveryStates::STATE_MACHINE,
            'Bestellstatus',
            'Order state',
            [
                ['technicalName' => ProductionState::STATE, 'de' => 'In Fertigung', 'en' => 'In production'],
            ],
            [
                ['actionName' => ProductionState::ACTION_START, 'from' => OrderDeliveryStates::STATE_OPEN, 'to' => ProductionState::STATE],
                ['actionName' => ProductionState::ACTION_DONE, 'from' => ProductionState::STATE, 'to' => OrderDeliveryStates::STATE_OPEN],
                ['actionName' => 'ship', 'from' => ProductionState::STATE, 'to' => OrderDeliveryStates::STATE_SHIPPED],
                ['actionName' => 'ship_partially', 'from' => ProductionState::STATE, 'to' => OrderDeliveryStates::STATE_PARTIALLY_SHIPPED],
                ['actionName' => 'cancel', 'from' => ProductionState::STATE, 'to' => OrderDeliveryStates::STATE_CANCELLED],
            ],
        ));
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
