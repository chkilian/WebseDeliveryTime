<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

/**
 * Lieferstatus „In Fertigung“: Namen für Status, Übergänge, Mail und Zusatzfelder der Lieferung.
 */
final class ProductionState
{
    public const STATE = 'webse_in_production';
    public const ACTION_START = 'webse_start_production';
    public const ACTION_DONE = 'webse_finish_production';

    public const MAIL_TYPE = 'order_delivery.state.webse_in_production';
    public const EVENT = 'state_enter.order_delivery.state.webse_in_production';

    /** Zusatzfelder der Lieferung (order_delivery.customFields), Y-m-d */
    public const FIELD_SHIP_FROM = 'webse_delivery_ship_from';
    public const FIELD_PRODUCTION_END = 'webse_delivery_production_end';

    public const MODE_AUTO = 'auto';
    public const MODE_MANUAL = 'manual';
}
