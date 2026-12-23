# Changelog (English)

## 0.2.0
- Preferred delivery date in cart and checkout (Display tab: offer, required, number of days). Only real delivery
  days can be chosen: from the latest shipping day of the cart plus transit time, without weekends and public
  holidays in the destination country and without days that would need shipping during a vacation. The choice is
  saved right away, checked again when ordering and stored in the order field `webse_delivery_date` (as in
  CheckoutEnhancer). A required preferred date blocks the order without a choice. The finish page shows it.
- Pickware DHL: For DHL shipping methods with preferred day enabled the plugin shows no own field. The
  "DHL Wunschpaket" form no longer offers days we cannot deliver on; an impossible preferred day set anyway is
  removed when ordering.
- "Configure" in Extensions opens the "Lieferzeit & Urlaub" page instead of the default configuration.
- All settings on the plugin page: the "calculate delivery time" switch per shipping method is now in the Transit
  time tab ("Shipping methods" card). The shipping method itself only shows the hint with a link. Stored values
  stay unchanged.
- Orders: column "Preferred date" (own preferred delivery date or Pickware DHL preferred day), highlighted.
- With a preferred date, the expected delivery of the order is the preferred date (order, mails, documents).
- Order → Delivery: with a preferred date (also DHL preferred day) the originally calculated delivery is shown
  struck through, also for older orders. The DHL preferred day becomes the expected delivery like our own
  preferred date.
- Pickware DHL: the preferred date prefills the DHL preferred day in the "Create shipping label" window
  (editable there, also for older orders). Setting "Use preferred date for the DHL label", on by default.
  No effect without Pickware DHL.
- Order → Delivery: "Ship by" highlighted (like Amazon), calculated back from the latest delivery date or the
  preferred date (transit time, shipping days, holidays, vacation), red when overdue. With a preferred date also
  "Ship not before", for DHL preferred day matching the hand-over 2 to 6 working days before.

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
  with unit tests.
- Part 2 (storefront): cart and checkout use the plugin's delivery date, the product page shows the
  delivery period in working days. All texts as snippets, tab "Text snippets".
- Vacation notice above or below the header, in the buy box, in the cart and on the confirm page
  (each switchable). The finish page shows the expected delivery.
- Made-to-order products (product → deliverability): product time = manufacturing time (per product or
  plugin default) instead of the product delivery time, plus transit time.
- Cut-off on the product page: "Order by today, 2:00 pm to receive your order by …" or as a
  countdown, loaded without HTTP cache.
- Order status "In production" with customer mail (flow): orders with made-to-order products move
  to production automatically when payment is received and to "In progress" at the planned end of
  production or when shipped, or the merchant sets the status on click. The delivery status stays
  "Open" until (partial) shipping. The order shows the planned shipping date.
- Mixed orders: the "being made" mail, the finish page and "My orders" show per item "Made for you"
  (with shipping date) or "Available immediately"; the cart marks made-to-order items. Unchanged mail
  texts of earlier versions are replaced on update.
- Product page in a plain style: "(FREE) Delivery 4 – 11 January. Order within …", below it
  "Available immediately". Occasions (display tab): "Arrives 4 days before Christmas", likewise
  St Nicholas, Easter, Mother's Day, Valentine's Day and custom occasions, each switchable. If a
  vacation extends delivery, an info icon with a tooltip after the delivery line explains why.
