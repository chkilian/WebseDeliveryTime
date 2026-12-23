# Changelog (Deutsch)

## 0.2.0
- Wunschliefertermin in Warenkorb und Bestellprüfung (Tab Anzeige: anbieten, Pflicht, Anzahl Tage). Wählbar sind
  nur echte Zustelltage: ab dem spätesten Versandtag des Warenkorbs plus Transportzeit, ohne Wochenende und
  Feiertage im Lieferland, ohne Tage, die nur mit Versand im Urlaub erreichbar wären. Die Wahl wird sofort gemerkt,
  beim Bestellen noch einmal geprüft und in das Bestellfeld `webse_delivery_date` geschrieben (wie im
  CheckoutEnhancer). Pflicht-Wunschtermin sperrt den Bestellabschluss ohne Auswahl. Die Abschlussseite nennt ihn.
- Pickware DHL: Bei DHL-Versandarten mit eingeschaltetem Wunschtag zeigt das Plugin kein eigenes Feld. Im
  Formular „DHL Wunschpaket“ fallen Tage weg, an denen wir nicht liefern können; ein trotzdem gesetzter
  unmöglicher Wunschtag wird beim Bestellen entfernt.
- „Konfigurieren“ unter Erweiterungen öffnet die Seite „Lieferzeit & Urlaub“ statt der Standard-Konfiguration.
- Alle Einstellungen auf der Plugin-Seite: Der Schalter „Lieferzeit berechnen“ je Versandart steht jetzt im Tab
  Transportzeit (Karte „Versandarten“). Die Versandart selbst zeigt nur noch den Hinweis mit Link. Gespeicherte
  Werte bleiben unverändert.
- Bestellungen: Spalte „Wunschtermin“ (eigener Wunschliefertermin oder DHL-Wunschtag von Pickware), hervorgehoben.
- Mit Wunschtermin ist die voraussichtliche Zustellung der Bestellung der Wunschtermin (Bestellung, Mails, Dokumente).
- Bestellung → Lieferung: Mit Wunschtermin (auch DHL-Wunschtag) steht die ursprünglich berechnete Zustellung
  durchgestrichen da, auch bei älteren Bestellungen. Der DHL-Wunschtag wird wie der eigene Wunschtermin zur
  voraussichtlichen Zustellung.
- Pickware DHL: Der Wunschtermin wird im Fenster „Versandetikett erstellen“ als DHL-Wunschtag vorbelegt
  (dort änderbar, auch bei älteren Bestellungen). Einstellung „Wunschtermin ins DHL-Etikett übernehmen“,
  Standard an. Ohne Pickware DHL ohne Wirkung.
- Bestellung → Lieferung: „Versand bis“ hervorgehoben (wie bei Amazon), aus dem spätesten Liefertermin bzw. dem
  Wunschtermin zurückgerechnet (Transportzeit, Versandtage, Feiertage, Urlaub), rot wenn überfällig. Mit Wunschtermin
  zusätzlich „Versand frühestens“, bei DHL-Wunschtag passend zur Einlieferung 2 bis 6 Werktage vorher.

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
