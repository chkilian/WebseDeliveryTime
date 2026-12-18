import template from './webse-delivery-time-settings.html.twig';
import './webse-delivery-time-settings.scss';

/**
 * Einstellungen → Erweiterungen → Lieferzeit & Urlaub. Verkaufskanal und Sprache gelten für alle Tabs;
 * Transportzeiten und Feiertage hängen am Land und gelten in allen Verkaufskanälen.
 */
Shopware.Component.register('webse-delivery-time-settings', {
    template,

    inject: ['acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return {
            salesChannelId: null,
            activeTab: 'vacation',
            isSaving: false,
            isSaveSuccessful: false,
        };
    },

    computed: {
        tabItems() {
            return ['vacation', 'transit', 'holiday', 'shipping', 'display'].map((name) => ({
                name,
                label: this.$t(`webse-delivery-time.tabs.${name}`),
            }));
        },

        canEdit() {
            return this.acl.can('system.system_config');
        },
    },

    methods: {
        onTabChange(item) {
            this.activeTab = typeof item === 'string' ? item : item?.name ?? 'vacation';
        },

        onChangeSalesChannel(salesChannelId) {
            this.salesChannelId = salesChannelId || null;
        },

        onChangeLanguage() {
            this.$refs.vacation?.load();
        },

        onCancel() {
            const target = this.$router.hasRoute('sw.settings.index.plugins') ? 'sw.settings.index.plugins' : 'sw.settings.index';
            this.$router.push({ name: target });
        },

        async onSave() {
            this.isSaveSuccessful = false;
            this.isSaving = true;
            try {
                // Alle Tabs bleiben eingehängt (v-show), jeder speichert seine eigenen Änderungen.
                await Promise.all(
                    ['transit', 'shipping', 'display']
                        .map((ref) => this.$refs[ref])
                        .filter((tab) => tab && typeof tab.save === 'function')
                        .map((tab) => tab.save()),
                );
                this.isSaveSuccessful = true;
            } catch (error) {
                this.createNotificationError({
                    message: error?.message || this.$t('webse-delivery-time.general.saveError'),
                });
            } finally {
                this.isSaving = false;
            }
        },
    },
});
