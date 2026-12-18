# Changelog (English)

## 0.1.0
- First version, part 1 (administration): settings page "Delivery Time & Vacation" under Settings → Extensions with the tabs
  vacation, transit time, public holidays, shipping & cut-off and display, per sales channel and
  language.
- Transit time per shipping method and country with a country default and Saturday delivery, bulk edit.
- Statutory holidays for Germany per federal state, Austria and Switzerland; add custom holidays
  and switch off computed ones.
- Shipping method: notice that the delivery time comes from the plugin, Shopware field locked.
- Product → deliverability: "Individual delivery time" with its own text.
- Order → general → info: preferred delivery date, DHL preferred day (Pickware) and expected
  delivery.
- Calculation core for the delivery date (cut-off, vacation, holidays, restock time, transit time)
  with unit tests. Storefront output follows in part 2.
