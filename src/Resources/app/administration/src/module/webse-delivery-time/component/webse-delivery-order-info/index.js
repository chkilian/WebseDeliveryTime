import template from './webse-delivery-order-info.html.twig';
import { formatDate } from '../../util/config';

/**
 * Bestellung → Allgemein → Info: Wunschliefertermin (eigener oder DHL-Wunschtag von Pickware)
 * und berechneter Liefertermin der ersten Lieferung.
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

        hasContent() {
            return !!(this.wishDate || this.dhlPreferredDay || this.deliveryRange);
        },
    },

    methods: {
        formatDate,
    },
});
