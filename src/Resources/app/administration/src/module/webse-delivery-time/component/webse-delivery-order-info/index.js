import template from './webse-delivery-order-info.html.twig';
import { formatDate } from '../../util/config';

/**
 * Bestellung → Allgemein → Info: Wunschliefertermin (eigener oder DHL-Wunschtag von Pickware)
 * und berechneter Liefertermin der ersten Lieferung, bei Produkten in Fertigung der geplante Versand.
 */
Shopware.Component.register('webse-delivery-order-info', {
    template,

    props: {
        order: {
            type: Object,
            required: false,
            default: null,
        },
    },

    computed: {
        customFields() {
            return this.order?.customFields || {};
        },

        wishDate() {
            return this.customFields.webse_delivery_date || null;
        },

        dhlPreferredDay() {
            return this.customFields.pickware_dhl_preferred_day || null;
        },

        delivery() {
            const deliveries = this.order?.deliveries;
            if (!deliveries) {
                return null;
            }

            return Array.from(deliveries)[0] ?? null;
        },

        deliveryRange() {
            if (!this.delivery?.shippingDateEarliest) {
                return null;
            }
            const earliest = formatDate(this.delivery.shippingDateEarliest);
            const latest = formatDate(this.delivery.shippingDateLatest);

            return earliest === latest ? earliest : `${earliest} – ${latest}`;
        },

        /**
         * Mit Wunschtermin (eigener oder DHL-Wunschtag): der ursprünglich berechnete Zeitraum, durchgestrichen
         * angezeigt. Neue Bestellungen merken ihn an der Lieferung, bei älteren ist er noch der Liefertermin.
         */
        originalRange() {
            if (!(this.wishDate || this.dhlPreferredDay) || !this.delivery) {
                return null;
            }
            const fields = this.delivery.customFields || {};
            if (fields.webse_delivery_original_earliest) {
                const earliest = formatDate(fields.webse_delivery_original_earliest);
                const latest = formatDate(fields.webse_delivery_original_latest || fields.webse_delivery_original_earliest);

                return earliest === latest ? earliest : `${earliest} – ${latest}`;
            }

            return this.deliveryRange;
        },

        /**
         * Liefertermin neben dem durchgestrichenen Zeitraum nur, wenn er vom Wunschtermin abweicht
         * (z. B. nach hinten geschoben, weil die Fertigung länger dauert).
         */
        currentRange() {
            if (!this.originalRange) {
                return this.deliveryRange;
            }
            const fields = this.delivery?.customFields || {};
            if (!fields.webse_delivery_original_earliest) {
                return null;
            }
            const wish = formatDate(this.wishDate || this.dhlPreferredDay);

            return this.deliveryRange && this.deliveryRange !== wish ? this.deliveryRange : null;
        },

        /** Produkte in Fertigung: geplanter Versand (ab Fertigungsende), gespeichert beim Bestellabschluss. */
        productionRange() {
            const fields = this.delivery?.customFields || {};
            const from = fields.webse_delivery_ship_from;
            const to = fields.webse_delivery_production_end;
            if (!from) {
                return null;
            }

            return !to || to === from ? formatDate(from) : `${formatDate(from)} – ${formatDate(to)}`;
        },

        hasContent() {
            return !!(this.wishDate || this.dhlPreferredDay || this.deliveryRange || this.productionRange);
        },
    },

    methods: {
        formatDate,
    },
});
