import template from './webse-delivery-country-card.html.twig';

/**
 * Karte „Transportzeit“ auf der Länderseite. Bearbeitet den Eintrag ohne Versandart (gilt für
 * alle Versandarten); er wird mit dem Land gespeichert. Abweichungen je Versandart stehen im
 * Tab „Transportzeit“ der Seite Lieferzeit & Urlaub.
 */
Shopware.Component.register('webse-delivery-country-card', {
    template,

    inject: ['repositoryFactory'],

    props: {
        country: {
            type: Object,
            required: true,
        },
        disabled: {
            type: Boolean,
            required: false,
            default: false,
        },
    },

    computed: {
        transits() {
            return this.country?.extensions?.webseDeliveryTransits ?? null;
        },

        defaultTransit() {
            if (!this.transits) {
                return null;
            }

            return Array.from(this.transits).find((transit) => !transit.shippingMethodId) ?? null;
        },

        deviationCount() {
            if (!this.transits) {
                return 0;
            }

            return Array.from(this.transits).filter((transit) => !!transit.shippingMethodId).length;
        },

        minDays() {
            return this.defaultTransit?.minDays ?? null;
        },

        maxDays() {
            return this.defaultTransit?.maxDays ?? null;
        },

        saturdayDelivery() {
            return this.defaultTransit?.saturdayDelivery ?? false;
        },
    },

    methods: {
        ensureTransit() {
            if (this.defaultTransit) {
                return this.defaultTransit;
            }
            const repository = this.repositoryFactory.create(this.transits.entity, this.transits.source);
            const transit = repository.create(Shopware.Context.api);
            transit.countryId = this.country.id;
            transit.shippingMethodId = null;
            transit.minDays = 0;
            transit.maxDays = 0;
            transit.saturdayDelivery = false;
            this.transits.add(transit);

            return transit;
        },

        update(field, value) {
            if (!this.transits) {
                return;
            }
            const transit = this.ensureTransit();
            if (field === 'saturdayDelivery') {
                transit.saturdayDelivery = !!value;

                return;
            }
            const number = Math.max(0, parseInt(value, 10) || 0);
            transit[field] = number;
            if (field === 'minDays' && transit.maxDays < number) {
                transit.maxDays = number;
            }
        },
    },
});
