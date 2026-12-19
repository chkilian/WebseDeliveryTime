<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Aufräumen eines Zwischenstands (nur Entwicklung, 19.12.2026): „In Fertigung“ war kurz ein Lieferstatus.
 * Lieferungen darin gehen zurück auf „Offen“, die Übergänge verschwinden. Den Status selbst löscht die
 * Migration nur, wenn ihn keine Statushistorie mehr nennt (Fremdschlüssel ohne Kaskade).
 */
class Migration1797552400RemoveProductionDeliveryState extends MigrationStep
{
    private const OLD_STATE = 'webse_in_production';

    public function getCreationTimestamp(): int
    {
        return 1797552400;
    }

    public function update(Connection $connection): void
    {
        $machineId = $connection->fetchOne(
            'SELECT `id` FROM `state_machine` WHERE `technical_name` = :name',
            ['name' => OrderDeliveryStates::STATE_MACHINE],
        );
        if ($machineId === false) {
            return;
        }
        $oldId = $connection->fetchOne(
            'SELECT `id` FROM `state_machine_state` WHERE `state_machine_id` = :machine AND `technical_name` = :name',
            ['machine' => $machineId, 'name' => self::OLD_STATE],
        );
        if ($oldId === false) {
            return;
        }
        $openId = $connection->fetchOne(
            'SELECT `id` FROM `state_machine_state` WHERE `state_machine_id` = :machine AND `technical_name` = :name',
            ['machine' => $machineId, 'name' => OrderDeliveryStates::STATE_OPEN],
        );

        if ($openId !== false) {
            $connection->executeStatement(
                'UPDATE `order_delivery` SET `state_id` = :open WHERE `state_id` = :old',
                ['open' => $openId, 'old' => $oldId],
            );
        }
        $connection->executeStatement(
            'DELETE FROM `state_machine_transition` WHERE `from_state_id` = :old OR `to_state_id` = :old',
            ['old' => $oldId],
        );

        $inHistory = $connection->fetchOne(
            'SELECT 1 FROM `state_machine_history` WHERE `from_state_id` = :old OR `to_state_id` = :old LIMIT 1',
            ['old' => $oldId],
        );
        if ($inHistory === false) {
            $connection->executeStatement('DELETE FROM `state_machine_state_translation` WHERE `state_machine_state_id` = :old', ['old' => $oldId]);
            $connection->executeStatement('DELETE FROM `state_machine_state` WHERE `id` = :old', ['old' => $oldId]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
