import template from './webse-delivery-vacation-tab.html.twig';
import { formatDate, toDateOnly } from '../../util/config';

const { Criteria } = Shopware.Data;

/**
 * Tab „Urlaub“: Urlaube des gewählten Verkaufskanals (ohne Auswahl: für alle Verkaufskanäle).
 * Texte (Name, Hinweis, Produkthinweis) gelten für die oben gewählte Sprache.
 */
Shopware.Component.register('webse-delivery-vacation-tab', {
    template,

    inject: ['repositoryFactory'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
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
            vacations: [],
            draft: null,
            deleteCandidate: null,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('webse_delivery_vacation');
        },

        columns() {
            return [
                { property: 'name', label: this.$t('webse-delivery-time.vacation.name'), primary: true },
                { property: 'dateFrom', label: this.$t('webse-delivery-time.vacation.dateFrom') },
                { property: 'dateTo', label: this.$t('webse-delivery-time.vacation.dateTo') },
                { property: 'lastShippingDate', label: this.$t('webse-delivery-time.vacation.lastShippingDate') },
                { property: 'noticeFrom', label: this.$t('webse-delivery-time.vacation.noticeFrom') },
                { property: 'active', label: this.$t('webse-delivery-time.vacation.active') },
            ];
        },

        draftValid() {
            return !!this.draft?.dateFrom && !!this.draft?.dateTo && toDateOnly(this.draft.dateFrom) <= toDateOnly(this.draft.dateTo);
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
        formatDate,

        async load() {
            this.isLoading = true;
            const criteria = new Criteria(1, 100);
            criteria.addFilter(Criteria.equals('salesChannelId', this.salesChannelId));
            criteria.addSorting(Criteria.sort('dateFrom', 'DESC'));
            try {
                this.vacations = Array.from(await this.repository.search(criteria, Shopware.Context.api));
            } catch {
                this.vacations = [];
            } finally {
                this.isLoading = false;
            }
        },

        onAdd() {
            const vacation = this.repository.create(Shopware.Context.api);
            vacation.salesChannelId = this.salesChannelId;
            vacation.active = true;
            // Standardtexte vorbefüllen (Christian 19.12.2026), änderbar; Platzhalter [von], [bis], [versand_ab].
            vacation.noticeText = this.$t('webse-delivery-time.vacation.noticeTextPlaceholder');
            vacation.productNote = this.$t('webse-delivery-time.vacation.productNotePlaceholder');
            this.draft = vacation;
        },

        async onEdit(item) {
            this.draft = await this.repository.get(item.id, Shopware.Context.api);
        },

        async onSaveDraft() {
            if (!this.draftValid) {
                return;
            }
            ['dateFrom', 'dateTo', 'lastShippingDate', 'noticeFrom'].forEach((field) => {
                this.draft[field] = toDateOnly(this.draft[field]);
            });
            this.isLoading = true;
            try {
                await this.repository.save(this.draft, Shopware.Context.api);
                this.draft = null;
                await this.load();
            } catch {
                this.createNotificationError({ message: this.$t('webse-delivery-time.general.saveError') });
            } finally {
                this.isLoading = false;
            }
        },

        async onConfirmDelete() {
            const item = this.deleteCandidate;
            this.deleteCandidate = null;
            if (!item) {
                return;
            }
            await this.repository.delete(item.id, Shopware.Context.api);
            await this.load();
        },
    },
});
