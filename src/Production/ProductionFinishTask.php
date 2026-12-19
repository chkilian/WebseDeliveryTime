<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Stündlich: Bestellungen „In Fertigung“ am geplanten Fertigungsende auf „In Bearbeitung“ (Ablauf „Automatisch“).
 */
class ProductionFinishTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'webse_delivery_time.production_finish';
    }

    public static function getDefaultInterval(): int
    {
        return 3600;
    }
}
