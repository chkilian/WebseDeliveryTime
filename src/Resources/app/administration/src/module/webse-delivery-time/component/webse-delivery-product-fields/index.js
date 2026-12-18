import template from './webse-delivery-product-fields.html.twig';

const FIELD_ACTIVE = 'webse_delivery_custom_active';
const FIELD_TEXT = 'webse_delivery_custom_text';

/**
 * Produkt → Lieferbarkeit: Checkbox „Individuelle Lieferzeit“ und der Text dazu (je Sprache).
 * Gespeichert als Zusatzfelder des Produkts; Varianten erben die Werte des Hauptprodukts.
 */
Shopware.Component.register('webse-delivery-product-fields', {
    template,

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

        effectiveActive() {
            return (this.ownActive ?? (this.hasParent ? this.parentActive : null)) === true;
        },
    },

    methods: {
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
