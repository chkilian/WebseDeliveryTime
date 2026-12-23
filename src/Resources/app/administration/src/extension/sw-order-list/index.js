import template from './sw-order-list.html.twig';
import { formatDate } from '../../module/webse-delivery-time/util/config';

const FIELD_WISH_DATE = 'webse_delivery_date';

/**
 * Bestellungen: Spalte „Wunschtermin“ mit dem Wunschliefertermin des Kunden (Zusatzfeld webse_delivery_date,
 * auch aus dem CheckoutEnhancer) oder dem DHL-Wunschtag von Pickware. Hervorgehoben, damit er beim Versand
 * nicht übersehen wird.
 */
Shopware.Component.override('sw-order-list', {
    template,

    methods: {
        getOrderColumns() {
            const columns = this.$super('getOrderColumns');

            columns.push({
                property: 'webseWishDate',
                label: 'webse-delivery-time.order.wishDateColumn',
                allowResize: true,
                sortable: false,
            });

            return columns;
        },

        webseWishDate(order) {
            const fields = order?.customFields ?? {};

            return fields[FIELD_WISH_DATE] || fields.pickware_dhl_preferred_day || null;
        },

        webseFormatWishDate(value) {
            return formatDate(value);
        },
    },
});
