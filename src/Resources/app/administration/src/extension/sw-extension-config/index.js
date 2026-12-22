/**
 * „Konfigurieren“ unter Erweiterungen → Meine Erweiterungen öffnet für dieses Plugin die eigene Seite
 * „Lieferzeit & Urlaub“ statt der Standard-Konfiguration (alle Einstellungen der config.xml stehen dort).
 */
Shopware.Component.override('sw-extension-config', {
    methods: {
        async createdComponent() {
            if (this.namespace === 'WebseDeliveryTime') {
                await this.$router.replace({ name: 'webse.delivery.time.index' });
                return;
            }

            await this.$super('createdComponent');
        },
    },
});
