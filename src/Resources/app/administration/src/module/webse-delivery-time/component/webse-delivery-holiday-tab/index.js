import template from './webse-delivery-holiday-tab.html.twig';
import { configKey, CONFIG_DOMAIN, formatDate, toDateOnly } from '../../util/config';

const { Criteria } = Shopware.Data;

/**
 * Tab „Feiertage“: Vorschau der Feiertage eines Landes und Bundeslands für ein Jahr,
 * eigene Feiertage ergänzen und gerechnete abschalten. Vorbelegt mit Land und Bundesland
 * des Versandlagers aus dem Tab „Versand & Annahmeschluss“.
 */
Shopware.Component.register('webse-delivery-holiday-tab', {
    template,

    inject: ['repositoryFactory', 'webseDeliveryTimeApiService', 'systemConfigApiService'],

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
            countryId: null,
            stateId: null,
            year: new Date().getFullYear(),
            supported: true,
            holidays: [],
            draft: null,
        };
    },

    computed: {
        holidayRepository() {
            return this.repositoryFactory.create('webse_delivery_holiday');
        },

        stateCriteria() {
            const criteria = new Criteria(1, 100);
            criteria.addFilter(Criteria.equals('countryId', this.countryId));
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            return criteria;
        },
    },

    watch: {
        salesChannelId() {
            this.loadWarehouse();
        },
    },

    created() {
        this.loadWarehouse();
    },

    methods: {
        formatDate,

        weekday(date) {
            return new Date(`${date}T12:00:00`).toLocaleDateString(undefined, { weekday: 'short' });
        },

        async loadWarehouse() {
            const [global, channel] = await Promise.all([
                this.systemConfigApiService.getValues(CONFIG_DOMAIN, null),
                this.salesChannelId ? this.systemConfigApiService.getValues(CONFIG_DOMAIN, this.salesChannelId) : Promise.resolve({}),
            ]);
            const value = (name) => channel[configKey(name)] ?? global[configKey(name)] ?? null;
            this.countryId = value('warehouseCountryId') ?? (await this.germanyId());
            this.stateId = value('warehouseStateId');
            await this.load();
        },

        async germanyId() {
            const criteria = new Criteria(1, 1);
            criteria.addFilter(Criteria.equals('iso', 'DE'));
            const result = await this.repositoryFactory.create('country').searchIds(criteria, Shopware.Context.api);

            return result.data?.[0] ?? null;
        },

        onChangeCountry(countryId) {
            this.countryId = countryId;
            this.stateId = null;
            this.load();
        },

        async load() {
            if (!this.countryId) {
                this.holidays = [];

                return;
            }
            this.isLoading = true;
            try {
                const result = await this.webseDeliveryTimeApiService.holidays(this.countryId, this.stateId, this.year);
                this.supported = result.supported;
                this.holidays = result.holidays;
            } catch {
                this.holidays = [];
            } finally {
                this.isLoading = false;
            }
        },

        async onToggleExcluded(holiday) {
            if (!this.canEdit) {
                return;
            }
            if (holiday.excluded && holiday.id) {
                await this.holidayRepository.delete(holiday.id, Shopware.Context.api);
            } else {
                const entry = this.holidayRepository.create(Shopware.Context.api);
                entry.countryId = this.countryId;
                entry.countryStateId = this.stateId;
                entry.date = holiday.date;
                entry.name = holiday.name;
                entry.recurring = false;
                entry.excluded = true;
                await this.holidayRepository.save(entry, Shopware.Context.api);
            }
            await this.load();
        },

        async onDeleteCustom(holiday) {
            await this.holidayRepository.delete(holiday.id, Shopware.Context.api);
            await this.load();
        },

        onAdd() {
            const entry = this.holidayRepository.create(Shopware.Context.api);
            entry.countryId = this.countryId;
            entry.countryStateId = this.stateId;
            entry.recurring = false;
            entry.excluded = false;
            this.draft = entry;
        },

        async onSaveDraft() {
            this.draft.date = toDateOnly(this.draft.date);
            try {
                await this.holidayRepository.save(this.draft, Shopware.Context.api);
                this.draft = null;
                await this.load();
            } catch {
                this.createNotificationError({ message: this.$t('webse-delivery-time.general.saveError') });
            }
        },
    },
});
