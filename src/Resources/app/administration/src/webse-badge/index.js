/**
 * Badge „Webse“ für alle Erweiterungen der Administration aus Webse-Plugins.
 *
 * Diesen Ordner unverändert in jedes Webse-Plugin mit Administration kopieren und in
 * main.js als Erstes importieren: import './webse-badge';
 * Mehrere Plugins bringen ihn mit, registriert wird alles nur einmal.
 *
 * - Komponente <webse-badge /> für eigene Stellen (Felder, Karten, Seitenköpfe)
 * - Kachel in Einstellungen → Erweiterungen (Route „webse.*“ oder „wcw.*“)
 * - Menüpunkt im Hauptmenü (Route „webse.*“ oder „wcw.*“)
 * - Kopf der Plugin-Konfiguration (Erweiterungen → Konfigurieren) für Plugins „Webse…“,
 *   damit auch Plugins ohne eigenen Admin-Code ein Badge haben
 *
 * Farben: Hintergrund #009ee0, Schrift weiß (Regel vom 18.12.2026).
 */
import './webse-badge.scss';
import settingsItemTemplate from './sw-settings-item.html.twig';
import adminMenuItemTemplate from './sw-admin-menu-item.html.twig';
import meteorPageTemplate from './sw-meteor-page.html.twig';

const { Component } = Shopware;

const WEBSE_ROUTE = /^(webse|wcw)[.-]/;

function routeTarget(to) {
    if (typeof to === 'string') {
        return to;
    }

    return to?.name ?? to?.path ?? '';
}

if (!Component.getComponentRegistry().has('webse-badge')) {
    Component.register('webse-badge', {
        template: '<span class="webse-badge" title="Erweiterung von Webse">Webse</span>',
    });
}

// Ältere Fassung in WebseDeliveryTime setzte window.webseSettingsItemBadge.
if (!window.webseBadgeKit && !window.webseSettingsItemBadge) {
    window.webseBadgeKit = true;
    window.webseSettingsItemBadge = true;

    Component.override('sw-settings-item', {
        template: settingsItemTemplate,

        computed: {
            isWebseItem() {
                const target = String(routeTarget(this.to));

                return WEBSE_ROUTE.test(target) || target.includes('/webse/');
            },
        },
    });

    Component.override('sw-admin-menu-item', {
        template: adminMenuItemTemplate,

        computed: {
            isWebseMenuEntry() {
                return WEBSE_ROUTE.test(String(this.entry?.path ?? ''));
            },
        },
    });

    Component.override('sw-meteor-page', {
        template: meteorPageTemplate,

        computed: {
            isWebseExtensionConfig() {
                const route = this.$route;

                return route?.name === 'sw.extension.config'
                    && String(route.params?.namespace ?? '').startsWith('Webse');
            },
        },
    });
}
