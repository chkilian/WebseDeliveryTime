import template from './webse-delivery-config-tab.html.twig';
import { ALERT_VARIANTS, CONFIG_DOMAIN, DEFAULT_OCCASIONS, DISPLAY_FIELDS, SHIPPING_FIELDS, WEEKDAYS, configKey } from '../../util/config';

const { Criteria } = Shopware.Data;

/**
 * Tabs „Versand & Annahmeschluss“ und „Anzeige“: Plugin-Konfiguration je Verkaufskanal.
 * Für einen einzelnen Verkaufskanal heißt ein leeres Feld bzw. „Wie alle Verkaufskanäle“:
 * der Wert wird von „Alle Verkaufskanäle“ übernommen.
 */
Shopware.Component.register('webse-delivery-config-tab', {
    template,

    inject: ['systemConfigApiService'],

    props: {
        section: {
            type: String,
            required: true,
            validator: (value) => ['shipping', 'display'].includes(value),
        },
        salesChannelId: {
            type: String,
            required: false,
            default: null,
        },
        canEdit: {
            type: Boolean,
            required: false,
            default: true,
        },
    },

    data() {
        return {
            isLoading: false,
            values: {},
            inherited: {},
            original: '{}',
        };
    },

    computed: {
        fields() {
            return this.section === 'shipping' ? SHIPPING_FIELDS : DISPLAY_FIELDS;
        },

        isChannel() {
            return !!this.salesChannelId;
        },

        cutoffFields() {
            return this.fields.filter((field) => field.type === 'time');
        },

        displayGroups() {
            return ['date', 'occasion', 'notice', 'wish'].map((group) => ({
                name: group,
                fields: this.fields.filter((field) => field.group === group),
            }));
        },

        /**
         * Kacheln für die Farbe des Urlaubshinweises. Beim Verkaufskanal zusätzlich „Wie alle
         * Verkaufskanäle“ (null).
         */
        variantTiles() {
            const inheritedValue = this.inherited.noticeVariant || 'warning';
            const tiles = ALERT_VARIANTS.map((variant) => ({
                ...variant,
                label: this.$t(`webse-delivery-time.config.variant.${variant.value}`),
            }));
            if (this.isChannel) {
                const source = ALERT_VARIANTS.find((variant) => variant.value === inheritedValue) ?? ALERT_VARIANTS[4];
                tiles.unshift({
                    ...source,
                    value: null,
                    label: `${this.$t('webse-delivery-time.config.inherit')} (${this.$t(`webse-delivery-time.config.variant.${source.value}`)})`,
                });
            }

            return tiles;
        },

        selectedVariant() {
            const value = this.values.noticeVariant ?? null;

            return value === null && !this.isChannel ? 'warning' : value;
        },

        productionModeField() {
            return SHIPPING_FIELDS.find((field) => field.name === 'productionMode');
        },

        /** Anlässe: gespeicherte Liste, sonst die geerbte (Verkaufskanal), sonst die Standardliste. */
        occasionRows() {
            const rows = this.values.occasions ?? this.inherited.occasions ?? DEFAULT_OCCASIONS;

            return Array.isArray(rows) ? rows : DEFAULT_OCCASIONS;
        },

        weekdayOptions() {
            return WEEKDAYS.map((day) => ({ value: day.id, label: this.$t(`webse-delivery-time.weekday.${day.key}`) }));
        },

        boolOptions() {
            const options = [
                { value: 'true', label: this.$t('webse-delivery-time.general.yes') },
                { value: 'false', label: this.$t('webse-delivery-time.general.no') },
            ];
            if (this.isChannel) {
                options.unshift({ value: 'inherit', label: this.$t('webse-delivery-time.config.inherit') });
            }

            return options;
        },

        stateCriteria() {
            const criteria = new Criteria(1, 100);
            const countryId = this.values.warehouseCountryId ?? this.inherited.warehouseCountryId ?? null;
            if (countryId) {
                criteria.addFilter(Criteria.equals('countryId', countryId));
            }
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            return criteria;
        },
    },

    watch: {
        salesChannelId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        label(name) {
            return this.$t(`webse-delivery-time.config.${name}`);
        },

        help(name) {
            const key = `webse-delivery-time.config.${name}Help`;

            return this.$te(key) ? this.$t(key) : null;
        },

        placeholder(name) {
            if (!this.isChannel) {
                return null;
            }
            const value = this.inherited[name];
            if (value === null || value === undefined || value === '') {
                return this.$t('webse-delivery-time.config.inherit');
            }

            return `${this.$t('webse-delivery-time.config.inherit')}: ${Array.isArray(value) ? value.join(', ') : value}`;
        },

        boolValue(name) {
            const value = this.values[name];
            if (value === null || value === undefined) {
                if (this.isChannel) {
                    return 'inherit';
                }

                // Nie gespeichert: Standardwert aus util/config.js (wie in der config.xml)
                return this.fields.find((field) => field.name === name)?.default ? 'true' : 'false';
            }

            return value ? 'true' : 'false';
        },

        selectVariant(value) {
            if (!this.canEdit) {
                return;
            }
            this.values.noticeVariant = value;
        },

        /** Hilfetext passend zum gewählten Ablauf (productionMode_autoHelp / _manualHelp). */
        productionMode(value) {
            return `productionMode_${value === 'manual' ? 'manual' : 'auto'}`;
        },

        selectOptions(field) {
            const options = field.options.map((value) => ({
                value,
                label: this.$t(`webse-delivery-time.config.${field.name}_${value}`),
            }));
            if (this.isChannel) {
                options.unshift({ value: 'inherit', label: this.$t('webse-delivery-time.config.inherit') });
            }

            return options;
        },

        occasionName(row) {
            return row.key ? this.$t(`webse-delivery-time.config.occasion.${row.key}`) : (row.name || '');
        },

        /** Änderung an einer Zeile: Liste kopieren, damit sie als eigener Wert gespeichert wird. */
        updateOccasion(index, changes) {
            const rows = this.occasionRows.map((row) => ({ ...row }));
            rows[index] = { ...rows[index], ...changes };
            this.values.occasions = rows;
        },

        addOccasion() {
            this.values.occasions = [
                ...this.occasionRows.map((row) => ({ ...row })),
                { key: null, name: '', rule: 'fixed', date: '', active: true },
            ];
        },

        removeOccasion(index) {
            this.values.occasions = this.occasionRows.filter((row, position) => position !== index).map((row) => ({ ...row }));
        },

        setBool(name, selected) {
            this.values[name] = selected === 'inherit' ? null : selected === 'true';
        },

        async load() {
            this.isLoading = true;
            try {
                const [global, channel] = await Promise.all([
                    this.systemConfigApiService.getValues(CONFIG_DOMAIN, null),
                    this.isChannel ? this.systemConfigApiService.getValues(CONFIG_DOMAIN, this.salesChannelId) : Promise.resolve({}),
                ]);
                const source = this.isChannel ? channel : global;
                const values = {};
                const inherited = {};
                this.fields.forEach(({ name }) => {
                    values[name] = source[configKey(name)] ?? null;
                    inherited[name] = global[configKey(name)] ?? null;
                });
                this.values = values;
                this.inherited = inherited;
                this.original = JSON.stringify(values);
            } finally {
                this.isLoading = false;
            }
        },

        async save() {
            if (JSON.stringify(this.values) === this.original) {
                return;
            }
            const payload = {};
            this.fields.forEach(({ name, type }) => {
                let value = this.values[name];
                if (value === '' || (Array.isArray(value) && value.length === 0 && this.isChannel)) {
                    value = null;
                }
                if (type === 'int' && value !== null) {
                    value = Math.max(0, parseInt(value, 10) || 0);
                }
                if (type === 'time' && value !== null && !/^\d{1,2}:\d{2}$/.test(String(value).trim())) {
                    throw new Error(this.$t('webse-delivery-time.config.invalidTime', { field: this.label(name) }));
                }
                payload[configKey(name)] = value;
            });
            await this.systemConfigApiService.saveValues(payload, this.salesChannelId);
            await this.load();
        },
    },
});
