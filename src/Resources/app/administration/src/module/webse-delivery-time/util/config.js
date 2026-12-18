/**
 * Felder der Plugin-Konfiguration (Domain WebseDeliveryTime.config), wie sie die Tabs
 * „Versand & Annahmeschluss“ und „Anzeige“ zeigen. Die Standardwerte stehen in config.xml.
 */
export const CONFIG_DOMAIN = 'WebseDeliveryTime.config';

export const WEEKDAYS = [
    { id: '1', key: 'Monday' },
    { id: '2', key: 'Tuesday' },
    { id: '3', key: 'Wednesday' },
    { id: '4', key: 'Thursday' },
    { id: '5', key: 'Friday' },
    { id: '6', key: 'Saturday' },
    { id: '7', key: 'Sunday' },
];

export const SHIPPING_FIELDS = [
    { name: 'shippingWeekdays', type: 'weekdays' },
    ...WEEKDAYS.map((day) => ({ name: `cutoff${day.key}`, type: 'time', weekday: day.key })),
    { name: 'handlingMin', type: 'int' },
    { name: 'handlingMax', type: 'int' },
    { name: 'warehouseCountryId', type: 'country' },
    { name: 'warehouseStateId', type: 'state' },
    { name: 'timezone', type: 'text' },
];

export const DISPLAY_FIELDS = [
    { name: 'showProductPage', type: 'bool', group: 'date' },
    { name: 'showListing', type: 'bool', group: 'date' },
    { name: 'showCart', type: 'bool', group: 'date' },
    { name: 'showCheckout', type: 'bool', group: 'date' },
    { name: 'showFinish', type: 'bool', group: 'date' },
    { name: 'showCountdown', type: 'bool', group: 'date' },
    { name: 'noticeAboveHeader', type: 'bool', group: 'notice' },
    { name: 'noticeBelowHeader', type: 'bool', group: 'notice' },
    { name: 'noticeBuyBox', type: 'bool', group: 'notice' },
    { name: 'noticeCart', type: 'bool', group: 'notice' },
    { name: 'noticeCheckout', type: 'bool', group: 'notice' },
    { name: 'wishDateEnabled', type: 'bool', group: 'wish' },
    { name: 'wishDateRequired', type: 'bool', group: 'wish' },
    { name: 'wishDateDays', type: 'int', group: 'wish' },
];

export function configKey(name) {
    return `${CONFIG_DOMAIN}.${name}`;
}

/**
 * Datum (Y-m-d oder ISO) als TT.MM.JJJJ.
 */
export function formatDate(value) {
    if (!value) {
        return '–';
    }
    const [year, month, day] = String(value).substring(0, 10).split('-');

    return `${day}.${month}.${year}`;
}

/**
 * Ein Datumsfeld als reiner Kalendertag (Y-m-d) in der Zeitzone des Browsers. Der Datepicker
 * kann einen Zeitpunkt in UTC liefern (z. B. 2026-12-22T23:00:00Z für den 23.12.), der sonst
 * beim Speichern einen Tag zu früh landet.
 */
export function toDateOnly(value) {
    if (!value) {
        return null;
    }
    const text = String(value);
    if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
        return text;
    }
    const date = new Date(text);
    if (Number.isNaN(date.getTime())) {
        return text.substring(0, 10);
    }
    const pad = (number) => String(number).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}
