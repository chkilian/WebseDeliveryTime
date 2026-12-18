import template from './webse-delivery-transit-tab.html.twig';

const { Criteria } = Shopware.Data;

/**
 * Tab „Transportzeit“: alle Länder mit ihrer Transportzeit (gleiche Daten wie die Karte auf der
 * Länderseite) und Abweichungen je Versandart. Gespeichert wird über „Speichern“ der Seite.
 */
Shopware.Component.register('webse-delivery-transit-tab', {
    template,

    inject: ['repositoryFactory'],

    props: {
        canEdit: {
            type: Boolean,
            required: false,
            default: true,
        },
    },

    data() {
        return {
            isLoading: false,
            showInactive: false,
            search: '',
            rows: [],
            deviations: [],
            removedDeviationIds: [],
            selected: {},
            bulk: { minDays: null, maxDays: null, saturdayDelivery: 'keep' },
        };
    },

    computed: {
        transitRepository() {
            return this.repositoryFactory.create('webse_delivery_transit');
        },

        countryRepository() {
            return this.repositoryFactory.create('country');
        },

        visibleRows() {
            const term = this.search.trim().toLowerCase();

            return this.rows.filter((row) => {
                if (!this.showInactive && !row.country.active) {
                    return false;
                }
                if (!term) {
                    return true;
                }
                const name = (row.country.translated?.name || row.country.name || '').toLowerCase();

                return name.includes(term) || (row.country.iso || '').toLowerCase() === term;
            });
        },

        selectedCount() {
            return Object.values(this.selected).filter(Boolean).length;
        },

        allVisibleSelected() {
            return this.visibleRows.length > 0 && this.visibleRows.every((row) => this.selected[row.country.id]);
        },

        saturdayOptions() {
            return [
                { value: 'keep', label: this.$t('webse-delivery-time.transit.bulkKeep') },
                { value: 'yes', label: this.$t('webse-delivery-time.general.yes') },
                { value: 'no', label: this.$t('webse-delivery-time.general.no') },
            ];
        },

        configuredCount() {
            return this.rows.filter((row) => row.transit.minDays !== null && row.transit.minDays !== undefined).length;
        },

        shippingMethodCriteria() {
            const criteria = new Criteria(1, 100);
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            return criteria;
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            try {
                const countryCriteria = new Criteria(1, 500);
                countryCriteria.addSorting(Criteria.sort('position', 'ASC'));
                countryCriteria.addSorting(Criteria.sort('name', 'ASC'));

                const transitCriteria = new Criteria(1, 500);
                transitCriteria.addFilter(Criteria.equals('shippingMethodId', null));

                const deviationCriteria = new Criteria(1, 500);
                deviationCriteria.addFilter(Criteria.not('AND', [Criteria.equals('shippingMethodId', null)]));
                deviationCriteria.addAssociation('country');
                deviationCriteria.addAssociation('shippingMethod');

                const [countries, transits, deviations] = await Promise.all([
                    this.countryRepository.search(countryCriteria, Shopware.Context.api),
                    this.transitRepository.search(transitCriteria, Shopware.Context.api),
                    this.transitRepository.search(deviationCriteria, Shopware.Context.api),
                ]);

                const byCountry = {};
                Array.from(transits).forEach((transit) => {
                    byCountry[transit.countryId] = transit;
                });

                this.rows = Array.from(countries).map((country) => ({
                    country,
                    transit: byCountry[country.id] ?? this.createTransit(country.id, null),
                }));
                this.deviations = Array.from(deviations);
                this.removedDeviationIds = [];
                this.selected = {};
            } finally {
                this.isLoading = false;
            }
        },

        toggleAllVisible(value) {
            const selected = { ...this.selected };
            this.visibleRows.forEach((row) => {
                selected[row.country.id] = !!value;
            });
            this.selected = selected;
        },

        /**
         * Mehrfachänderung: setzt die Werte für alle angehakten Länder. Gespeichert wird mit „Speichern“.
         * Leere Felder bleiben unverändert.
         */
        applyBulk() {
            const min = this.bulk.minDays;
            const max = this.bulk.maxDays;
            this.rows.forEach(({ country, transit }) => {
                if (!this.selected[country.id]) {
                    return;
                }
                if (min !== null && min !== '') {
                    transit.minDays = min;
                }
                if (max !== null && max !== '') {
                    transit.maxDays = max;
                }
                if (this.bulk.saturdayDelivery !== 'keep') {
                    transit.saturdayDelivery = this.bulk.saturdayDelivery === 'yes';
                }
            });
            this.selected = {};
        },

        createTransit(countryId, shippingMethodId) {
            const transit = this.transitRepository.create(Shopware.Context.api);
            transit.countryId = countryId;
            transit.shippingMethodId = shippingMethodId;
            transit.minDays = null;
            transit.maxDays = null;
            transit.saturdayDelivery = false;

            return transit;
        },

        onAddDeviation() {
            this.deviations.push(this.createTransit(null, null));
        },

        onRemoveDeviation(index) {
            const [removed] = this.deviations.splice(index, 1);
            if (removed && !removed._isNew) {
                this.removedDeviationIds.push(removed.id);
            }
        },

        /**
         * Nur Zeilen mit Werten werden gespeichert. Ein leeres Feld „bis“ übernimmt „von“.
         */
        isFilled(transit) {
            return transit.minDays !== null && transit.minDays !== undefined && transit.minDays !== '';
        },

        normalize(transit) {
            transit.minDays = Math.max(0, parseInt(transit.minDays, 10) || 0);
            const max = parseInt(transit.maxDays, 10);
            transit.maxDays = Number.isNaN(max) ? transit.minDays : Math.max(transit.minDays, max);
        },

        async save() {
            const changed = [];
            const removed = [...this.removedDeviationIds];

            this.rows.forEach(({ transit }) => {
                if (!this.isFilled(transit)) {
                    // Geleerte Werte: Eintrag entfernen, das Land hat dann keine Transportzeit.
                    if (!transit._isNew) {
                        removed.push(transit.id);
                    }

                    return;
                }
                this.normalize(transit);
                if (transit._isNew || this.transitRepository.hasChanges(transit)) {
                    changed.push(transit);
                }
            });

            this.deviations.forEach((transit) => {
                if (!transit.countryId || !transit.shippingMethodId || !this.isFilled(transit)) {
                    return;
                }
                this.normalize(transit);
                if (transit._isNew || this.transitRepository.hasChanges(transit)) {
                    changed.push(transit);
                }
            });

            if (changed.length === 0 && removed.length === 0) {
                return;
            }

            if (changed.length > 0) {
                await this.transitRepository.saveAll(changed, Shopware.Context.api);
            }
            if (removed.length > 0) {
                await this.transitRepository.syncDeleted(removed, Shopware.Context.api);
            }
            await this.load();
        },
    },
});
