import template from './webse-delivery-product-fields.html.twig';

const FIELD_ACTIVE = 'webse_delivery_custom_active';
const FIELD_TEXT = 'webse_delivery_custom_text';
const FIELD_MANUFACTURING = 'webse_delivery_manufacturing';
const FIELD_MANUFACTURING_MIN = 'webse_delivery_manufacturing_min';
const FIELD_MANUFACTURING_MAX = 'webse_delivery_manufacturing_max';
const CONFIG_DOMAIN = 'WebseDeliveryTime.config';

/**
 * Produkt → Lieferbarkeit: Checkbox „Individuelle Lieferzeit“ und der Text dazu (je Sprache),
 * Schalter „Produkt in Fertigung“ mit optional eigener Herstellungszeit (leer = Plugin-Einstellung).
 * Gespeichert als Zusatzfelder des Produkts; Varianten erben die Werte des Hauptprodukts.
 */
Shopware.Component.register('webse-delivery-product-fields', {
    template,

    inject: ['systemConfigApiService'],

    props: {
        product: {
            type: Object,
            required: true,
        },
        parentProduct: {
            type: Object,
            required: false,
            default: () => ({}),
        },
        disabled: {
            type: Boolean,
            required: false,
            default: false,
        },
    },

    data() {
        return {
            defaultManufacturing: { min: 10, max: 15 },
        };
    },

    computed: {
        hasParent() {
            return !!this.parentProduct?.id;
        },

        ownActive() {
            return this.product.customFields?.[FIELD_ACTIVE] ?? null;
        },

        ownText() {
            return this.product.customFields?.[FIELD_TEXT] ?? null;
        },

        parentActive() {
            return this.parentProduct?.customFields?.[FIELD_ACTIVE] ?? null;
        },

        parentText() {
            return this.parentProduct?.translated?.customFields?.[FIELD_TEXT] ?? this.parentProduct?.customFields?.[FIELD_TEXT] ?? null;
        },

        ownManufacturing() {
            return this.product.customFields?.[FIELD_MANUFACTURING] ?? null;
        },

        parentManufacturing() {
            return this.parentProduct?.customFields?.[FIELD_MANUFACTURING] ?? null;
        },

        effectiveManufacturing() {
            return (this.ownManufacturing ?? (this.hasParent ? this.parentManufacturing : null)) === true;
        },

        ownManufacturingMin() {
            return this.product.customFields?.[FIELD_MANUFACTURING_MIN] ?? null;
        },

        ownManufacturingMax() {
            return this.product.customFields?.[FIELD_MANUFACTURING_MAX] ?? null;
        },

        parentManufacturingMin() {
            return this.parentProduct?.customFields?.[FIELD_MANUFACTURING_MIN] ?? null;
        },

        parentManufacturingMax() {
            return this.parentProduct?.customFields?.[FIELD_MANUFACTURING_MAX] ?? null;
        },

        effectiveActive() {
            return (this.ownActive ?? (this.hasParent ? this.parentActive : null)) === true;
        },
    },

    created() {
        this.loadDefaults();
    },

    methods: {
        async loadDefaults() {
            try {
                const values = await this.systemConfigApiService.getValues(CONFIG_DOMAIN, null);
                this.defaultManufacturing = {
                    min: values[`${CONFIG_DOMAIN}.manufacturingMin`] ?? 10,
                    max: values[`${CONFIG_DOMAIN}.manufacturingMax`] ?? 15,
                };
            } catch {
                // Platzhalter bleibt beim Standard des Plugins.
            }
        },

        manufacturingPlaceholder(value) {
            return this.$t('webse-delivery-time.product.manufacturingDefault', { value });
        },

        setManufacturing(value) {
            this.setField(FIELD_MANUFACTURING, value === null ? null : !!value);
        },

        setManufacturingDays(field, value) {
            // Leer oder 0 = Standard der Plugin-Seite
            const number = value === null || value === '' || value === undefined ? null : Math.max(0, parseInt(value, 10) || 0) || null;
            this.setField(field === 'min' ? FIELD_MANUFACTURING_MIN : FIELD_MANUFACTURING_MAX, number);
        },

        setField(field, value) {
            const customFields = { ...(this.product.customFields || {}) };
            if (value === null || value === undefined || value === '') {
                delete customFields[field];
            } else {
                customFields[field] = value;
            }
            this.product.customFields = Object.keys(customFields).length > 0 ? customFields : null;
        },

        setActive(value) {
            this.setField(FIELD_ACTIVE, value === null ? null : !!value);
        },

        setText(value) {
            this.setField(FIELD_TEXT, value);
        },
    },
});
