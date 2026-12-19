<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Stündlich: Lieferungen „In Fertigung“ am geplanten Fertigungsende zurück auf „Offen“ (Ablauf „Automatisch“).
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
