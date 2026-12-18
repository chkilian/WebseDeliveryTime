/**
 * Badge „Webse“ für jede Erweiterung der Administration aus einem Webse-Plugin.
 * Mehrere Webse-Plugins bringen dieselbe Komponente mit, registriert wird sie nur einmal.
 */
const { Component } = Shopware;

if (!Component.getComponentRegistry().has('webse-badge')) {
    Component.register('webse-badge', {
        template: '<span class="webse-badge" title="Erweiterung von Webse">Webse</span>',
    });
}
