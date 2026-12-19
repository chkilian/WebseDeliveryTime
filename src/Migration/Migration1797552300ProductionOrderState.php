<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Order\OrderStates;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Migration\Traits\StateMachineMigration;
use Shopware\Core\Migration\Traits\StateMachineMigrationImporter;
use Webse\DeliveryTime\Production\ProductionState;

/**
 * Bestellstatus „In Fertigung“ für Bestellungen mit Produkten in Fertigung (Christian 19.12.2026).
 * Der Lieferstatus bleibt dabei „Offen“ und geht beim Versand wie gewohnt auf (teilweise) versendet.
 * Offen/In Bearbeitung → In Fertigung → (Fertigung abgeschlossen) In Bearbeitung, außerdem
 * Abgeschlossen, Storniert und zurück auf Offen. „complete“, „cancel“ und „reopen“ heißen wie bei Shopware.
 */
class Migration1797552300ProductionOrderState extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797552300;
    }

    public function update(Connection $connection): void
    {
        $importer = new StateMachineMigrationImporter($connection);
        $importer->importStateMachine(new StateMachineMigration(
            OrderStates::STATE_MACHINE,
            'Bestellstatus',
            'Order state',
            [
                ['technicalName' => ProductionState::STATE, 'de' => 'In Fertigung', 'en' => 'In production'],
            ],
            [
                ['actionName' => ProductionState::ACTION_START, 'from' => OrderStates::STATE_OPEN, 'to' => ProductionState::STATE],
                ['actionName' => ProductionState::ACTION_START, 'from' => OrderStates::STATE_IN_PROGRESS, 'to' => ProductionState::STATE],
                ['actionName' => ProductionState::ACTION_DONE, 'from' => ProductionState::STATE, 'to' => OrderStates::STATE_IN_PROGRESS],
                ['actionName' => 'complete', 'from' => ProductionState::STATE, 'to' => OrderStates::STATE_COMPLETED],
                ['actionName' => 'cancel', 'from' => ProductionState::STATE, 'to' => OrderStates::STATE_CANCELLED],
                ['actionName' => 'reopen', 'from' => ProductionState::STATE, 'to' => OrderStates::STATE_OPEN],
            ],
        ));
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
