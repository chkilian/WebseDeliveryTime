import template from './webse-delivery-transit-tab.html.twig';

const { Criteria } = Shopware.Data;

const DEFAULT_KEY = 'default';
const FIELD_USE_SHOPWARE = 'webse_delivery_use_shopware';

/**
 * Tab „Transportzeit“: Versandart wählen, dann je Land die Transportzeit (min./max. Tage) und die
 * Samstagszustellung. „Alle Versandarten“ ist der Standard je Land (dieselben Werte wie auf der
 * Länderseite). Bei einer einzelnen Versandart überschreiben gefüllte Felder diesen Standard, leere
 * Felder übernehmen ihn. Versandarten mit Shopware-Lieferzeit stehen nicht in der Auswahl.
 * Gespeichert wird über „Speichern“ der Seite.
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
            countries: [],
            shippingMethods: [],
            shopwareMethods: [],
            methodKey: DEFAULT_KEY,
            // { [methodKey]: { [countryId]: transit } }
            transits: {},
            removedIds: [],
            selected: {},
            bulk: { minDays: null, maxDays: null, saturdayDelivery: 'keep' },
        };
    },

    computed: {
        transitRepository() {
            return this.repositoryFactory.create('webse_delivery_transit');
        },

        isDefault() {
            return this.methodKey === DEFAULT_KEY;
        },

        methodOptions() {
            return [
                { value: DEFAULT_KEY, label: this.$t('webse-delivery-time.transit.allMethods') },
                ...this.shippingMethods.map((method) => ({
                    value: method.id,
                    label: method.translated?.name || method.name,
                })),
            ];
        },

        methodHelpText() {
            const parts = [this.$t('webse-delivery-time.transit.methodHelp'), this.$t('webse-delivery-time.transit.methodRowsHelp')];
            if (this.shopwareMethods.length > 0) {
                parts.push(this.$t('webse-delivery-time.transit.shopwareMethods', { names: this.shopwareMethodNames }));
            }

            return parts.join(' ');
        },

        shopwareMethodNames() {
            return this.shopwareMethods.map((method) => method.translated?.name || method.name).join(', ');
        },

        rows() {
            const current = this.transits[this.methodKey] ?? {};
            const defaults = this.transits[DEFAULT_KEY] ?? {};

            return this.countries
                .filter((country) => current[country.id])
                .map((country) => ({
                    country,
                    transit: current[country.id],
                    fallback: this.isDefault ? null : defaults[country.id],
                }));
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
            return this.rows.filter((row) => this.isFilled(row.transit)).length;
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

                const methodCriteria = new Criteria(1, 100);
                methodCriteria.addFilter(Criteria.equals('active', true));
                methodCriteria.addSorting(Criteria.sort('position', 'ASC'));
                methodCriteria.addSorting(Criteria.sort('name', 'ASC'));

                const [countries, methods, transits] = await Promise.all([
                    this.repositoryFactory.create('country').search(countryCriteria, Shopware.Context.api),
                    this.repositoryFactory.create('shipping_method').search(methodCriteria, Shopware.Context.api),
                    this.loadAllTransits(),
                ]);

                this.countries = Array.from(countries);
                const allMethods = Array.from(methods);
                this.shippingMethods = allMethods.filter((method) => method.customFields?.[FIELD_USE_SHOPWARE] !== true);
                this.shopwareMethods = allMethods.filter((method) => method.customFields?.[FIELD_USE_SHOPWARE] === true);

                const map = {};
                Array.from(transits).forEach((transit) => {
                    const key = transit.shippingMethodId ?? DEFAULT_KEY;
                    map[key] = map[key] ?? {};
                    map[key][transit.countryId] = transit;
                });
                this.transits = map;
                this.removedIds = [];
                this.selected = {};

                if (!this.isDefault && !this.shippingMethods.some((method) => method.id === this.methodKey)) {
                    this.methodKey = DEFAULT_KEY;
                }
                this.ensureRows(DEFAULT_KEY);
                this.ensureRows(this.methodKey);
            } finally {
                this.isLoading = false;
            }
        },

        /**
         * Alle Transportzeiten seitenweise laden (die Admin-API erlaubt höchstens 500 je Abfrage).
         */
        async loadAllTransits() {
            const limit = 500;
            const all = [];
            for (let page = 1; page <= 50; page += 1) {
                const criteria = new Criteria(page, limit);
                criteria.addSorting(Criteria.sort('id', 'ASC'));
                // eslint-disable-next-line no-await-in-loop
                const result = Array.from(await this.transitRepository.search(criteria, Shopware.Context.api));
                all.push(...result);
                if (result.length < limit) {
                    break;
                }
            }

            return all;
        },

        /**
         * Legt für jedes Land einen (noch leeren) Eintrag der Versandart an, damit die Tabelle
         * vollständig ist. Leere Einträge werden nicht gespeichert.
         */
        ensureRows(key) {
            const current = { ...(this.transits[key] ?? {}) };
            const defaults = this.transits[DEFAULT_KEY] ?? {};
            this.countries.forEach((country) => {
                if (current[country.id]) {
                    return;
                }
                const transit = this.transitRepository.create(Shopware.Context.api);
                transit.countryId = country.id;
                transit.shippingMethodId = key === DEFAULT_KEY ? null : key;
                transit.minDays = null;
                transit.maxDays = null;
                transit.saturdayDelivery = defaults[country.id]?.saturdayDelivery ?? false;
                current[country.id] = transit;
            });
            this.transits = { ...this.transits, [key]: current };
        },

        onChangeMethod(value) {
            this.methodKey = value || DEFAULT_KEY;
            this.selected = {};
            this.ensureRows(this.methodKey);
        },

        placeholder(row, field) {
            const value = row.fallback?.[field];
            if (value === null || value === undefined || value === '') {
                return '';
            }

            return this.$t('webse-delivery-time.transit.inherited', { value });
        },

        toggleAllVisible(value) {
            const selected = { ...this.selected };
            this.visibleRows.forEach((row) => {
                selected[row.country.id] = !!value;
            });
            this.selected = selected;
        },

        selectedTransits() {
            return this.rows.filter((row) => this.selected[row.country.id]).map((row) => row.transit);
        },

        /**
         * Mehrfachänderung: setzt die Werte für alle angehakten Länder der gewählten Versandart.
         * Leere Felder bleiben unverändert. Gespeichert wird mit „Speichern“.
         */
        applyBulk() {
            const min = this.bulk.minDays;
            const max = this.bulk.maxDays;
            this.selectedTransits().forEach((transit) => {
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

        /**
         * Mehrfachänderung: Werte der angehakten Länder leeren (bei einer Versandart gilt dann
         * wieder der Standard des Landes).
         */
        clearBulk() {
            this.selectedTransits().forEach((transit) => {
                transit.minDays = null;
                transit.maxDays = null;
            });
            this.selected = {};
        },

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
            const removed = [];

            Object.values(this.transits).forEach((byCountry) => {
                Object.values(byCountry).forEach((transit) => {
                    if (!this.isFilled(transit)) {
                        // Geleerte Werte: Eintrag entfernen (Land ohne Transportzeit bzw. Standard des Landes).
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
