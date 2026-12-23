const { Application } = Shopware;
const { ApiService } = Shopware.Classes;

/**
 * Client für die Admin-API des Plugins (/api/_action/webse-delivery-time/…).
 */
class WebseDeliveryTimeApiService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = '_action/webse-delivery-time') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'webseDeliveryTimeApiService';
    }

    /**
     * @returns {Promise<{ supported: boolean, holidays: Array<{ date: string, name: string, source: string, excluded: boolean, id: ?string }> }>}
     */
    holidays(countryId, stateId, year) {
        return this.httpClient
            .get(`${this.getApiBasePath()}/holidays`, {
                params: { countryId, stateId: stateId || '', year },
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }

    /**
     * Versandtag einer Bestellung (Bestellung → Lieferung).
     *
     * @returns {Promise<{ latest: ?string, earliest: ?string, wish: boolean, dhlPreferredDay: boolean }>}
     */
    shippingDay(orderId) {
        return this.httpClient
            .get(`${this.getApiBasePath()}/order/${orderId}/shipping-day`, {
                headers: this.getBasicHeaders(),
            })
            .then((response) => ApiService.handleResponse(response));
    }
}

Application.addServiceProvider('webseDeliveryTimeApiService', () => {
    const initContainer = Application.getContainer('init');

    return new WebseDeliveryTimeApiService(initContainer.httpClient, Shopware.Service('loginService'));
});
