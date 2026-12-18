import template from './sw-settings-item.html.twig';

/**
 * Badge „Webse“ an den Kacheln in Einstellungen → Erweiterungen, deren Route mit „webse.“ beginnt
 * (alle Module der Webse-Plugins). Mehrere Webse-Plugins bringen diese Erweiterung mit,
 * angewendet wird sie nur einmal.
 */
if (!window.webseSettingsItemBadge) {
    window.webseSettingsItemBadge = true;

    Shopware.Component.override('sw-settings-item', {
        template,

        computed: {
            isWebseItem() {
                const to = this.to;
                const target = typeof to === 'string' ? to : (to?.name ?? to?.path ?? '');

                return String(target).startsWith('webse.') || String(target).includes('/webse/');
            },
        },
    });
}
