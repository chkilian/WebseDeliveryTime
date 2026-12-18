import './snippet';
import './page/webse-delivery-time-settings';
import './component/webse-delivery-vacation-tab';
import './component/webse-delivery-transit-tab';
import './component/webse-delivery-holiday-tab';
import './component/webse-delivery-config-tab';
import './component/webse-delivery-country-card';
import './component/webse-delivery-order-info';
import './component/webse-delivery-product-fields';

Shopware.Module.register('webse-delivery-time', {
    type: 'plugin',
    name: 'webse-delivery-time.general.title',
    title: 'webse-delivery-time.general.title',
    description: 'webse-delivery-time.general.description',
    color: 'var(--sw-color-module-neutral-default)',
    icon: 'regular-calendar',
    favicon: 'icon-module-settings.svg',

    routes: {
        index: {
            component: 'webse-delivery-time-settings',
            path: 'index',
            meta: {
                parentPath: 'sw.settings.index',
                privilege: 'system.system_config',
            },
        },
    },

    settingsItem: {
        group: 'commerce',
        to: 'webse.delivery.time.index',
        icon: 'regular-calendar',
        privilege: 'system.system_config',
    },
});
