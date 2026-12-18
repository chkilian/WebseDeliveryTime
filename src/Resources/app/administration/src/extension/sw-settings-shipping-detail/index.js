import template from './sw-settings-shipping-detail.html.twig';

/**
 * Versandart: Die Lieferzeit kommt aus „Lieferzeit & Urlaub“ (Transportzeit je Land und
 * Versandart). Das Shopware-Feld bleibt gespeichert, weil Shopware es verlangt, ist aber
 * gesperrt und wird nicht gerechnet, solange das Plugin aktiv ist.
 */
Shopware.Component.override('sw-settings-shipping-detail', {
    template,
});
