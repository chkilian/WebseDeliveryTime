import template from './webse-delivery-snippet-tab.html.twig';

/**
 * Tab „Textbausteine“: alle Shop-Texte des Plugins (Snippets webseDeliveryTime.*), nach Stelle im
 * Shop in Karten gruppiert. Über das Globus-Symbol öffnet Shopware die Bearbeitung je
 * Textbaustein-Set (Sprache). Gespeichert wird direkt in der Modalbox, nicht über „Speichern“ der Seite.
 */
const GROUPS = [
    {
        name: 'productPage',
        snippets: [
            { key: 'available' },
            { key: 'deliveryPeriodDays', placeholders: '%from%, %to%' },
            { key: 'deliveryPeriodDaysSingle', placeholders: '%days%' },
            { key: 'deliveryPeriodDaysVacation', placeholders: '%from%, %to%' },
            { key: 'deliveryPeriodDaysSingleVacation', placeholders: '%days%' },
            { key: 'orderUntilDeadline', placeholders: '%deadline%, %date%' },
            { key: 'deadlineToday', placeholders: '%time%' },
            { key: 'deadlineTomorrow', placeholders: '%time%' },
            { key: 'deadlineWeekday', placeholders: '%weekday%, %time%' },
            { key: 'orderWithinDelivery', placeholders: '%time%, %date%' },
            { key: 'orderUntilDeadlineFree', placeholders: '%deadline%, %date%' },
            { key: 'orderWithinDeliveryFree', placeholders: '%time%, %date%' },
            { key: 'deliveryDateRange', placeholders: '%from%, %to%' },
            { key: 'occasionHint', placeholders: '%days%, %occasion%' },
            { key: 'occasionHintSingle', placeholders: '%occasion%' },
            { key: 'occasion.valentine' },
            { key: 'occasion.easter' },
            { key: 'occasion.mothersDay' },
            { key: 'occasion.nicholas' },
            { key: 'occasion.christmas' },
            { key: 'hours', placeholders: '%hours%, %minutes%' },
            { key: 'minutes', placeholders: '%minutes%' },
        ],
    },
    {
        name: 'checkout',
        snippets: [
            { key: 'deliveryPeriod' },
            { key: 'deliveryPeriodRange', placeholders: '%from%, %to%' },
            { key: 'deliveryPeriodDay', placeholders: '%date%' },
            { key: 'expectedDelivery' },
            { key: 'lineItemManufacturing' },
            { key: 'lineItemManufacturingShip', placeholders: '%date%' },
            { key: 'lineItemAvailable' },
        ],
    },
    {
        name: 'vacation',
        snippets: [
            { key: 'vacationNotice', placeholders: '%from%, %to%, %shipFrom%', type: 'textarea' },
            { key: 'vacationNoticeProduct', placeholders: '%shipFrom%', type: 'textarea' },
            { key: 'vacationTooltip', placeholders: '%from%, %to%, %shipFrom%', type: 'textarea' },
        ],
    },
    {
        name: 'wishDate',
        snippets: [
            { key: 'wishDate' },
            { key: 'wishDatePlaceholder' },
            { key: 'wishDateHelp', type: 'textarea' },
        ],
    },
];

Shopware.Component.register('webse-delivery-snippet-tab', {
    template,

    computed: {
        groups() {
            return GROUPS.map((group) => ({
                name: group.name,
                title: this.$t(`webse-delivery-time.snippets.groups.${group.name}`),
                snippets: group.snippets.map((snippet) => ({
                    ...snippet,
                    snippet: `webseDeliveryTime.${snippet.key}`,
                    label: this.$t(`webse-delivery-time.snippets.labels.${snippet.key}`),
                    hint: snippet.placeholders
                        ? this.$t('webse-delivery-time.snippets.placeholders', { list: snippet.placeholders })
                        : null,
                })),
            }));
        },
    },
});
