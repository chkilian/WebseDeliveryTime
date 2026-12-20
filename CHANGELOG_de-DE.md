# Changelog (Deutsch)

## 0.1.0
- Erste Version, Teil 1 (Administration): Einstellungsseite „Lieferzeit & Urlaub“ unter Einstellungen → Erweiterungen mit den Tabs
  Urlaub, Transportzeit, Feiertage, Versand & Annahmeschluss und Anzeige, je Verkaufskanal und
  Sprache.
- Transportzeit je Versandart und Land mit Standard je Land und Samstagszustellung, Mehrfachänderung.
- Gesetzliche Feiertage für Deutschland je Bundesland, Österreich und die Schweiz, eigene
  Feiertage ergänzen und gerechnete abschalten.
- Versandart: Hinweis, dass die Lieferzeit aus dem Plugin kommt, Shopware-Feld gesperrt.
- Produkt → Lieferbarkeit: „Individuelle Lieferzeit“ mit eigenem Text.
- Bestellung → Allgemein → Info: Wunschliefertermin, DHL-Wunschtag (Pickware) und
  voraussichtliche Zustellung.
- Rechenkern für den Liefertermin (Annahmeschluss, Urlaub, Feiertage, Wiederauffüllzeit,
  Transportzeit) mit Unit-Tests.
- Teil 2 (Shop): Warenkorb und Checkout rechnen den Liefertermin mit dem Plugin, die Produktseite
  zeigt den Lieferzeitraum in Werktagen. Alle Texte als Textbausteine, Tab „Textbausteine“.
- Urlaubshinweis über oder unter dem Header, in der Kaufbox, im Warenkorb und auf der
  Bestellprüfung (je schaltbar). Bestellabschluss zeigt die voraussichtliche Zustellung.
- Produkte in Fertigung (Produkt → Lieferbarkeit): Produktzeit = Herstellungszeit (je Produkt oder
  Standard der Plugin-Seite) statt der Lieferzeit des Produkts, dazu die Transportzeit.
- Annahmeschluss auf der Produktseite: „Bestellen Sie bis heute, 14:00 Uhr, dann erhalten Sie Ihre
  Bestellung bis …“ oder als Countdown, ohne HTTP-Cache nachgeladen.
- Bestellstatus „In Fertigung“ mit Kundenmail (Flow): Bestellungen mit Produkten in Fertigung gehen
  automatisch mit dem Zahlungseingang in Fertigung und am geplanten Fertigungsende oder beim Versand
  auf „In Bearbeitung“, oder der Händler setzt den Status per Klick. Der Lieferstatus bleibt „Offen“
  bis zum (teilweisen) Versand. Die Bestellung zeigt den geplanten Versand.
- Gemischte Bestellungen: Mail „wird gefertigt“, Abschlussseite und „Meine Bestellungen“ zeigen je
  Artikel „Wird für Sie gefertigt“ (mit Versanddatum) oder „Sofort lieferbar“, der Warenkorb markiert
  Artikel in Fertigung. Unveränderte Mailtexte früherer Stände werden beim Update ersetzt.
- Produktseite schlicht wie im Vorbild: „(GRATIS) Lieferung 4. – 11. Januar. Bestellung innerhalb …“,
  darunter „Sofort verfügbar“. Anlässe (Tab Anzeige): „Kommt 4 Tage vor Weihnachten an“, ebenso
  Nikolaus, Ostern, Muttertag, Valentinstag und eigene Anlässe, je schaltbar. Verlängert ein Urlaub
  die Lieferung, erklärt ein Info-Symbol mit Tooltip hinter der Lieferzeile den Grund.
