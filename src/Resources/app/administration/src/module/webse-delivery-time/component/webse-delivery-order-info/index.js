import template from './webse-delivery-order-info.html.twig';
import { formatDate } from '../../util/config';

/**
 * Bestellung → Allgemein → Info: Wunschliefertermin (eigener oder DHL-Wunschtag von Pickware)
 * und berechneter Liefertermin der ersten Lieferung, bei Produkten in Fertigung der geplante Versand.
 */
Shopware.Component.register('webse-delivery-order-info', {
    template,

    inject: ['webseDeliveryTimeApiService'],

    props: {
        order: {
            type: Object,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            shipping: { latest: null, earliest: null, dhlPreferredDay: false },
        };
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

        /** Versand bis: Lieferung noch offen und der Tag ist heute oder vorbei. */
        shippingDue() {
            const state = this.delivery?.stateMachineState?.technicalName;
            if (!this.shipping.latest || state !== 'open') {
                return null;
            }
            const today = new Date();
            const pad = (value) => String(value).padStart(2, '0');
            const todayString = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;

            if (this.shipping.latest < todayString) {
                return 'overdue';
            }

            return this.shipping.latest === todayString ? 'today' : null;
        },

        hasContent() {
            return !!(this.wishDate || this.dhlPreferredDay || this.deliveryRange || this.productionRange || this.shipping.latest);
        },
    },

    watch: {
        'order.id': {
            immediate: true,
            handler() {
                this.loadShipping();
            },
        },
    },

    methods: {
        formatDate,

        /** Mit Wochentag wie „Di., 05.01.2027“. */
        formatDay(value) {
            if (!value) {
                return '–';
            }
            const [year, month, day] = String(value).substring(0, 10).split('-').map(Number);
            try {
                return new Date(year, month - 1, day).toLocaleDateString(this.$i18n?.locale || 'de-DE', {
                    weekday: 'short',
                    day: '2-digit',
                    month: '2-digit',
                    year: 'numeric',
                });
            } catch {
                return formatDate(value);
            }
        },

        async loadShipping() {
            this.shipping = { latest: null, earliest: null, dhlPreferredDay: false };
            if (!this.order?.id) {
                return;
            }
            try {
                const result = await this.webseDeliveryTimeApiService.shippingDay(this.order.id);
                this.shipping = {
                    latest: result?.latest ?? null,
                    earliest: result?.latest && result?.earliest && result.earliest !== result.latest ? result.earliest : null,
                    dhlPreferredDay: !!result?.dhlPreferredDay,
                };
            } catch {
                // Ohne Versandtag bleibt der Block wie bisher.
            }
        },
    },
});
