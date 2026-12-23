import template from './sw-settings-shipping-detail.html.twig';

const FIELD_USE_SHOPWARE = 'webse_delivery_use_shopware';

/**
 * Versandart: Hinweis, ob die Lieferzeit aus „Lieferzeit & Urlaub“ berechnet wird (Standard: Produktzeit +
 * Transportzeit je Land) oder die Shopware-Lieferzeit der Versandart gilt (Zusatzfeld webse_delivery_use_shopware).
 * Umgestellt wird auf der Plugin-Seite (Tab Transportzeit, Karte Versandarten), damit alle Einstellungen an
 * einer Stelle liegen. Das Shopware-Feld ist nur gesperrt, solange die Plugin-Berechnung gilt.
 */
Shopware.Component.override('sw-settings-shipping-detail', {
    template,

    computed: {
        webseUsePluginDeliveryTime() {
            return this.shippingMethod?.customFields?.[FIELD_USE_SHOPWARE] !== true;
        },

        webseDeliveryTimeLocked() {
            return this.webseUsePluginDeliveryTime && !this.shippingMethod?.isNew();
        },
    },
});
