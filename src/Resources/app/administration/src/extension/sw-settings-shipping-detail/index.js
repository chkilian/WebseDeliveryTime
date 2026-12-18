import template from './sw-settings-shipping-detail.html.twig';

const FIELD_USE_SHOPWARE = 'webse_delivery_use_shopware';

/**
 * Versandart: Je Versandart wählbar, ob die Lieferzeit aus „Lieferzeit & Urlaub“ berechnet wird
 * (Standard: Bearbeitungszeit + Transportzeit je Land) oder die Shopware-Lieferzeit der Versandart gilt,
 * z. B. bei Abholung im Lager. Gespeichert im Zusatzfeld webse_delivery_use_shopware der Versandart.
 * Das Shopware-Feld ist nur gesperrt, solange die Plugin-Berechnung gilt.
 */
Shopware.Component.override('sw-settings-shipping-detail', {
    template,

    computed: {
        webseUsePluginDeliveryTime: {
            get() {
                return this.shippingMethod?.customFields?.[FIELD_USE_SHOPWARE] !== true;
            },
            set(value) {
                if (!this.shippingMethod) {
                    return;
                }

                this.shippingMethod.customFields = {
                    ...(this.shippingMethod.customFields ?? {}),
                    [FIELD_USE_SHOPWARE]: !value,
                };
            },
        },

        webseDeliveryTimeLocked() {
            return this.webseUsePluginDeliveryTime && !this.shippingMethod?.isNew();
        },
    },
});
