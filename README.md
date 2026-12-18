# WebseDeliveryTime – Lieferzeit & Urlaub

Rechnet aus den Shopware-Lieferzeiten ein konkretes Lieferdatum. Konzept:
https://claude.ai/artifact/67s89XVQZ738cgNKSMrMJb

- Die Shopware-Lieferzeit (Produkt, sonst Standard-Bearbeitungszeit des Plugins) ist die
  Bearbeitungszeit bis zum Versand. Dazu kommt die Transportzeit des Lieferlands (je Versandart
  abweichend möglich). Die Lieferzeit der Versandart wird nicht genutzt.
- Urlaub je Verkaufskanal, Feiertage im Bundesland des Lagers und Wochenenden sind keine
  Versandtage. Feiertage im Lieferland sind keine Zustelltage.
- Administration: Einstellungen → Shop-Einstellungen („Commerce“) → Urlaubseinstellung.

## Aufbau

| Pfad | Inhalt |
|---|---|
| `src/Calendar/` | Feiertage DE/AT/CH (ohne Abhängigkeiten), Kalender der Versand- und Zustelltage |
| `src/Calculation/` | Terminrechnung (Annahmeschluss, Bearbeitungs- und Transportzeit) |
| `src/Entity/`, `src/Migration/` | Urlaub (+ Übersetzung), Transportzeit, eigene Feiertage |
| `src/Service/HolidayService.php` | gerechnete plus eigene Feiertage aus der Datenbank |
| `src/Resources/config/config.xml` | Einstellungen je Verkaufskanal (Domain `WebseDeliveryTime.config`) |
| `src/Resources/app/administration/` | Einstellungsseite und Erweiterungen von Land, Versandart, Produkt, Bestellung |
| `tests/` | PHPUnit-Tests des Rechenkerns |

Zusatzfelder am Produkt: `webse_delivery_custom_active`, `webse_delivery_custom_text`.
Gelesen werden an der Bestellung `webse_delivery_date` (Wunschtermin) und
`pickware_dhl_preferred_day` (Pickware DHL).

Keine Kunden- oder Bestelldaten in eigenen Tabellen.

## Administration bauen

Die Admin-Dateien unter `src/Resources/public/administration` entstehen mit dem Admin-Build
der lokalen Docker-Umgebung (`bin/build-administration.sh`) und werden mit committet.
