import template from './webse-delivery-transit-tab.html.twig';

const { Criteria } = Shopware.Data;

const DEFAULT_KEY = 'default';
const FIELD_USE_SHOPWARE = 'webse_delivery_use_shopware';

/**
 * Tab „Transportzeit“: Versandart wählen, dann je Land die Transportzeit (min./max. Tage) und die
 * Samstagszustellung. „Alle Versandarten“ ist der Standard je Land. Bei einer
 * einzelnen Versandart überschreiben gefüllte Felder diesen Standard, leere
 * Felder übernehmen ihn. Versandarten mit Shopware-Lieferzeit stehen nicht in der Auswahl.
 * Darüber die Karte „Versandarten“: je aktiver Versandart der Schalter, ob die Lieferzeit aus dem Plugin
 * kommt oder die Shopware-Lieferzeit gilt (Zusatzfeld webse_delivery_use_shopware der Versandart).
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
            allMethods: [],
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

        shippingMethodRepository() {
            return this.repositoryFactory.create('shipping_method');
        },

        /**
         * Zusatzfelder der Versandart sind übersetzt. Der Schalter gilt für alle Sprachen, daher immer in
         * der Standardsprache lesen und schreiben (andere Sprachen fallen auf sie zurück).
         */
        systemLanguageContext() {
            return { ...Shopware.Context.api, languageId: Shopware.Context.api.systemLanguageId };
        },

        shippingMethods() {
            return this.allMethods.filter((method) => method.customFields?.[FIELD_USE_SHOPWARE] !== true);
        },

        shopwareMethods() {
            return this.allMethods.filter((method) => method.customFields?.[FIELD_USE_SHOPWARE] === true);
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
            const options = [
                { value: 'keep', label: this.$t('webse-delivery-time.transit.bulkKeep') },
                { value: 'yes', label: this.$t('webse-delivery-time.general.yes') },
                { value: 'no', label: this.$t('webse-delivery-time.general.no') },
            ];
            if (!this.isDefault) {
                options.push({ value: 'inherit', label: this.$t('webse-delivery-time.transit.standard') });
            }

            return options;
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
                    this.shippingMethodRepository.search(methodCriteria, this.systemLanguageContext),
                    this.loadAllTransits(),
                ]);

                this.countries = Array.from(countries);
                this.allMethods = Array.from(methods);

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
                // Standard des Landes: Samstag nein; je Versandart: leer = Standard des Landes.
                transit.saturdayDelivery = key === DEFAULT_KEY ? false : null;
                current[country.id] = transit;
            });
            this.transits = { ...this.transits, [key]: current };
        },

        usesPlugin(method) {
            return method.customFields?.[FIELD_USE_SHOPWARE] !== true;
        },

        /**
         * Schalter „Lieferzeit berechnen“ je Versandart. Aus: Shopware-Lieferzeit der Versandart (z. B. Abholung).
         */
        setUsesPlugin(method, value) {
            method.customFields = {
                ...(method.customFields ?? {}),
                [FIELD_USE_SHOPWARE]: !value,
            };
            if (!value && this.methodKey === method.id) {
                this.onChangeMethod(DEFAULT_KEY);
            }
        },

        methodName(method) {
            return method.translated?.name || method.name;
        },

        onChangeMethod(value) {
            this.methodKey = value || DEFAULT_KEY;
            this.selected = {};
            this.ensureRows(this.methodKey);
        },

        /**
         * Leeres Feld einer Versandart: Wert des Landes grau als Platzhalter.
         */
        placeholder(row, field) {
            const value = row.fallback?.[field];
            if (value === null || value === undefined || value === '') {
                return '';
            }

            return String(value);
        },

        saturdayValue(transit) {
            if (transit.saturdayDelivery === null || transit.saturdayDelivery === undefined) {
                return 'inherit';
            }

            return transit.saturdayDelivery ? 'yes' : 'no';
        },

        setSaturday(transit, value) {
            transit.saturdayDelivery = value === 'inherit' ? null : value === 'yes';
        },

        rowSaturdayOptions(row) {
            const inherited = row.fallback?.saturdayDelivery ? this.$t('webse-delivery-time.general.yes') : this.$t('webse-delivery-time.general.no');

            return [
                { value: 'inherit', label: this.$t('webse-delivery-time.transit.standardValue', { value: inherited }) },
                { value: 'yes', label: this.$t('webse-delivery-time.general.yes') },
                { value: 'no', label: this.$t('webse-delivery-time.general.no') },
            ];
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
                    this.setSaturday(transit, this.bulk.saturdayDelivery);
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
                if (!this.isDefault) {
                    transit.saturdayDelivery = null;
                }
            });
            this.selected = {};
        },

        hasValue(value) {
            return value !== null && value !== undefined && value !== '';
        },

        /**
         * Standard des Landes: gefüllt, sobald Tage eingetragen sind. Versandart: gefüllt, sobald Tage
         * oder Samstag vom Standard abweichen.
         */
        isFilled(transit) {
            if (!transit.shippingMethodId) {
                return this.hasValue(transit.minDays) || this.hasValue(transit.maxDays);
            }

            return this.hasValue(transit.minDays) || this.hasValue(transit.maxDays) || this.hasValue(transit.saturdayDelivery);
        },

        /**
         * Ein einzelner Tageswert gilt für beide Felder; „bis“ ist nie kleiner als „von“.
         * Bei einer Versandart ohne Tage bleiben beide leer (nur Samstag abweichend).
         */
        normalize(transit) {
            const min = parseInt(transit.minDays, 10);
            const max = parseInt(transit.maxDays, 10);
            if (Number.isNaN(min) && Number.isNaN(max)) {
                transit.minDays = null;
                transit.maxDays = null;
            } else {
                const from = Math.max(0, Number.isNaN(min) ? max : min);
                const to = Number.isNaN(max) ? from : Math.max(from, max);
                transit.minDays = from;
                transit.maxDays = to;
            }
            if (!transit.shippingMethodId && !this.hasValue(transit.saturdayDelivery)) {
                transit.saturdayDelivery = false;
            }
        },

        async save() {
            const methods = this.allMethods.filter((method) => this.shippingMethodRepository.hasChanges(method));
            if (methods.length > 0) {
                await this.shippingMethodRepository.saveAll(methods, this.systemLanguageContext);
            }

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
                if (methods.length > 0) {
                    await this.load();
                }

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
