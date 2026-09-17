# Angebote nach Typ und Erfolgsbilanz

Die Auswertung ist unter `/admin/offers/statistik` über „Angebote nach Typ“ in der Angebotsübersicht und der Statusauswertung erreichbar. Anmeldung sowie beide Berechtigungen `offers.view` und `offers.analytics` sind erforderlich. Sie umfasst den gesamten Angebotsbestand innerhalb der ausgewählten Filter, entsprechend der bestehenden Statusauswertung.

## Auswahl und Zählweise

- Grundlage ist `offers.offer_date`, nicht das technische Erstellungs-, Versand- oder Abschlussdatum. Angezeigt wird der **aktuelle** Status dieser Angebotskohorte, keine historische Statusaufnahme. Spätere Entscheidungen verändern auch frühere Monatsquoten.
- Standard beim Öffnen ohne Datumsfilter und beim Zurücksetzen: vollständiges aktuelles Kalenderjahr von 1. Januar bis 31. Dezember, Zeitraumtyp „Jahr“ (Zeitzone Europe/Vienna). Monat, Quartal und Jahr bestimmen den vollständigen Kalenderzeitraum anhand des Von-Datums; das Bis-Datum wird dabei ignoriert. Freie Auswahl berücksichtigt beide Datumsgrenzen einschließlich. Maximal zehn Jahre je Abruf.
- Die Schnellwahl trennt **Jahr** (Vorjahr / aktuelles Jahr) und **Teilzeitraum** (Ganzes Jahr, Q1–Q4, 1. HJ / 2. HJ). Quartale und Halbjahre gelten für das Jahr des ausgewählten Von-Datums, auch für manuell gewählte historische Jahre. Beim Jahreswechsel bleibt ein ausgewähltes Quartal oder Halbjahr erhalten; andere freie Zeiträume wechseln zum ganzen Zieljahr. „Ganzes Jahr“ hebt die Teilzeitraumauswahl auf. Jahr und Teilzeitraum sind separat markiert. Ein Klick wendet die Kombination direkt an und übernimmt auch gerade ausgewählte Sachbearbeiter-/Kundenfilter.
- Sachbearbeiter bezieht sich auf `offers.created_by`, Kunde auf `offers.customer_id`. Auswahlwerte umfassen auch inaktive Personen mit Angeboten. Branchen- und Niederlassungsfilter sind nicht Bestandteil dieser Version.
- Angebote ohne Angebotsdatum und Angebote im Papierkorb (`hidden_at`) bleiben ausgeschlossen. Archivierte Angebote werden mit ihrem aktuellen Status berücksichtigt.
- Aktivierte `offer_block_instances` werden mit `offer_blocks` verknüpft und durch `OfferBlockEditorRegistry::kind()` klassifiziert. Bibliothekskonfiguration und Instanzcode entsprechen der Erkennung in der Angebotsansicht. Änderungen an aktiven Blöcken oder Bibliothekskonfigurationen können damit die Zuordnung verändern.
- `freight_spot`: Tagespreisofferte; `sea_freight`: Seefracht; `intermodal_route`: Intermodal; `warehouse_logistics`: Lagerlogistik. Ohne diese speziellen Typen gilt ausschließlich Allgemein / Straße, auch ohne aktivierte Blöcke. Begleitblöcke wie Staffel, Freitext oder Kontakt erzeugen keine zusätzliche allgemeine Zuordnung.
- Jedes Angebot zählt einmal in der Gesamtzahl und höchstens einmal je Kategorie. Mehrfachzuordnungen und deren Summe stehen getrennt in den Kennzahlenkacheln.

## Kennzahlen und Diagramme

„Versendet“ bedeutet, dass `sent_at` gesetzt und nicht leer ist, unabhängig vom aktuellen Status. Angenommen, abgelehnt, abgelaufen und storniert folgen dem zentral normalisierten Angebotsstatus. Bekannte laufende Status bilden „Offen“; archivierte und unbekannte Status bilden „Sonstige / archiviert“.

Beide Quoten sind in der Kategorie- und Monatstabelle sichtbar:

- Erfolgsquote = angenommen / (angenommen + abgelehnt).
- Versandquote = angenommen / versendet.

Ohne Nenner erscheint „–“. Fehlende Versanddaten bei angenommenen Angeboten können Werte über 100 % bewirken; diese werden nicht künstlich begrenzt. Das Monatsdiagramm und seine Detailtabelle zeigen immer Januar bis Dezember des Jahres des Von-Datums, unabhängig vom übrigen Zeitraumfilter. Auch bei einer jahresübergreifenden Auswahl gilt das Jahr des Von-Datums. Sachbearbeiter- und Kundenfilter bleiben wirksam. Angebote außerhalb des gewählten Zeitraums, aber innerhalb dieses Kalenderjahres, fließen in den Verlauf ein. Monate ohne Entscheidungen bleiben als Lücken sichtbar.

Die Balken zeigen absolute Mengen. Der Donut verwendet **Kategoriezuordnungen** als Nenner und summiert sich damit auf 100 %. Die Tabelle zeigt zusätzlich den jeweiligen Anteil an allen eindeutigen Angeboten; diese Anteile können zusammen über 100 % liegen.

Ablehnungsgründe stammen bevorzugt aus dem historischen Angebotsfeld `rejection_reason_label`, sonst aus `offer_rejection_reasons.label`, auch bei inaktiven Katalogeinträgen. Ohne verfügbaren Grund erscheint „Ohne Angabe“. „Keine Rückmeldung“ aus Migration 224 wird regulär mitgezählt. Die Auswertung führt keine automatische Ablehnung aus und zählt `spot_price_requests` nicht zusätzlich als Angebote.

## Zeitraumvergleich

Im Filter „Vergleichen mit“ kann zusätzlich „Gleicher Zeitraum im Vorjahr“ oder „Freier Vergleichszeitraum“ gewählt werden. Beispiel: Q1/2026 wird automatisch mit 01.01.–31.03.2025 verglichen. Der Vorjahresmodus folgt Änderungen des Hauptzeitraums; freie Vergleichsdaten bleiben erhalten. Kalender-Monatsenden werden im Vorjahr beibehalten, einschließlich Februar in Schaltjahren.

Beide Zeiträume verwenden dieselben Sachbearbeiter-/Kundenfilter, Kategorie- und Statusregeln. Die Vergleichsübersicht zeigt eindeutige Angebote und Kategorien mit Anzahl sowie Erfolgsquote nebeneinander. Aufklappbare Details zeigen sämtliche Statuszahlen, Versand und beide Quoten. Kategoriezuordnungen und Angebote mit mehreren Typen werden ebenfalls für beide Zeiträume ausgewiesen.

Veränderung = Hauptzeitraum A minus Vergleichszeitraum B. Relative Mengenänderung = (A − B) / B; bei B = 0 bleibt sie undefiniert („–“). Quotenänderungen erscheinen in Prozentpunkten, nicht als relative Prozentänderung. Ist eine Quote undefiniert, ist auch ihre Differenz undefiniert. Es erfolgt keine Normalisierung unterschiedlich langer Zeiträume. Beide Auswertungen verwenden den heutigen Status; spätere Entscheidungen verändern historische Vergleichsergebnisse.

Die bestehenden Diagramme bleiben auf Hauptzeitraum A bezogen; dessen Monatsverlauf zeigt weiterhin das vollständige Kalenderjahr. Der Vergleich kann über „Kein Vergleich“ deaktiviert werden. Ungültige Vergleichsdaten führen zu einer Validierungsmeldung statt einer Teilauswertung. Die Berechnung liegt im separaten `OfferTypeComparisonService`, die Darstellung in `reports/offer-type-comparison.php`; keine neuen Zugriffsrechte, externen Dienste oder Schemaänderungen.

## Betrieb und Prüfung

Neue Klassen: `OfferTypeStatisticsController`, `OfferTypeStatisticsService`; View `reports/offer-types.php`; lokales CSS `offer-type-statistics.css`. Vier Diagrammtypen werden ohne JavaScript-Bibliothek oder externe Runtime-URLs als HTML/CSS/SVG ausgegeben. Tabellen liefern die exakten Werte auch ohne Diagramme. Auf kleinen Geräten sind die breiten Tabellen und das Zeitdiagramm innerhalb ihrer Container scrollbar.

Keine neue Migration, Cronaufgabe, Umgebungsvariable oder Rolle. Vorausgesetzt wird das aktuelle Anwendungsschema mit Angebotsbausteinen, Editor-Gruppen, `created_by`, `sent_at` und Ablehnungsgründen (unter anderem Migrationen 014 und 178). Berichtsanfragen lesen ausschließlich; fehlende Schemateile werden nicht während des Aufrufs angelegt. Deployment umfasst Controller, Service, View, Route, Navigation und CSS zusammen. Ein PDF-/Excel-Export ist nicht Bestandteil dieser Version.

Regressionen:

```sh
php tests/offer_type_statistics_test.php
php tests/offer_type_comparison_test.php
php tests/commercial_status_analysis_test.php
php tests/router_declarative_permissions_test.php
php tests/monolith_growth_guard_test.php
php tools/check-class-imports.php
node tests/offer_type_statistics_browser_test.js
```

Der Browsertest benötigt Playwright mit Chromium wie die bestehenden Browsertests. Er arbeitet ausschließlich mit einer lesegeschützten SQLite-Testdatenbank und lokal abgefangenen HTTP-Aufrufen, ohne Zugriff auf produktive Daten. Die Tests prüfen Mehrfachkategorien, deaktivierte/doppelte Blöcke, Quotennenner, Gründe, Datumsgrenzen, Filter, Berechtigungen, Escaping und mobile Darstellung.
