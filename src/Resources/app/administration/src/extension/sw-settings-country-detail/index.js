const { Criteria } = Shopware.Data;

/**
 * Lädt das Land mit seinen Transportzeiten, damit die Karte „Transportzeit“ sie bearbeiten kann
 * und „Speichern“ der Länderseite sie zusammen mit dem Land schreibt.
 */
Shopware.Component.override('sw-settings-country-detail', {
    methods: {
        loadEntityData() {
            if (typeof this.country?.isNew === 'function' && this.country.isNew()) {
                return false;
            }

            this.isLoading = true;
            const criteria = new Criteria(1, 1);
            criteria.addAssociation('webseDeliveryTransits');

            return this.countryRepository
                .get(this.countryId, Shopware.Context.api, criteria)
                .then((country) => {
                    this.country = country;
                    this.isLoading = false;
                    this.countryStateRepository = this.repositoryFactory.create(
                        this.country.states.entity,
                        this.country.states.source,
                    );
                })
                .catch(() => {
                    this.isLoading = false;
                });
        },
    },
});
