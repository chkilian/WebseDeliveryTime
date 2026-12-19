import template from './webse-delivery-snippet-tab.html.twig';

/**
 * Tab „Textbausteine“: alle Shop-Texte des Plugins (Snippets webseDeliveryTime.*). Über das
 * Globus-Symbol öffnet Shopware die Bearbeitung je Textbaustein-Set (Sprache). Gespeichert wird
 * direkt in der Modalbox, nicht über „Speichern“ der Seite.
 */
const SNIPPETS = [
    { key: 'deliveryPeriod' },
    { key: 'deliveryPeriodRange', placeholders: '%from%, %to%' },
    { key: 'deliveryPeriodDay', placeholders: '%date%' },
    { key: 'deliveryPeriodDays', placeholders: '%from%, %to%' },
    { key: 'deliveryPeriodDaysSingle', placeholders: '%days%' },
    { key: 'available' },
    { key: 'orderUntil', placeholders: '%time%' },
    { key: 'hours', placeholders: '%hours%, %minutes%' },
    { key: 'minutes', placeholders: '%minutes%' },
    { key: 'expectedDelivery' },
    { key: 'vacationNotice', placeholders: '%date%', type: 'textarea' },
    { key: 'wishDate' },
    { key: 'wishDatePlaceholder' },
    { key: 'wishDateHelp', type: 'textarea' },
];

Shopware.Component.register('webse-delivery-snippet-tab', {
    template,

    computed: {
        snippets() {
            return SNIPPETS.map((snippet) => ({
                ...snippet,
                snippet: `webseDeliveryTime.${snippet.key}`,
                label: this.$t(`webse-delivery-time.snippets.labels.${snippet.key}`),
                helpText: snippet.placeholders
                    ? this.$t('webse-delivery-time.snippets.placeholders', { list: snippet.placeholders })
                    : null,
            }));
        },
    },
});
