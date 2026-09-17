# Angebote nach Typ und Erfolgsbilanz

Die Auswertung ist unter `/admin/offers/statistik` über „Angebote nach Typ“ in der Angebotsübersicht und der Statusauswertung erreichbar. Anmeldung sowie beide Berechtigungen `offers.view` und `offers.analytics` sind erforderlich. Sie umfasst den gesamten Angebotsbestand innerhalb der ausgewählten Filter, entsprechend der bestehenden Statusauswertung.

## Auswahl und Zählweise

- Grundlage ist `offers.offer_date`, nicht das technische Erstellungs-, Versand- oder Abschlussdatum. Angezeigt wird der **aktuelle** Status dieser Angebotskohorte, keine historische Statusaufnahme. Spätere Entscheidungen verändern auch frühere Monatsquoten.
- Standard beim Öffnen ohne Datumsfilter und beim Zurücksetzen: vollständiges aktuelles Kalenderjahr von 1. Januar bis 31. Dezember, Zeitraumtyp „Jahr“ (Zeitzone Europe/Vienna). Monat, Quartal und Jahr bestimmen den vollständigen Kalenderzeitraum anhand des Von-Datums; das Bis-Datum wird dabei ignoriert. Freie Auswahl berücksichtigt beide Datumsgrenzen einschließlich. Maximal zehn Jahre je Abruf.
- Die Schnellwahl trennt **Jahr** (Vorjahr / aktuelles Jahr) und **Teilzeitraum** (Ganzes Jahr, Q1–Q4, 1. HJ / 2. HJ). Die Quartalsbuttons lassen sich unabhängig ein- und ausschalten: beispielsweise Q1 + Q3 ohne Q2. Halbjahre ersetzen die Auswahl durch Q1 + Q2 bzw. Q3 + Q4. „Ganzes Jahr“ oder das Abwählen des letzten Quartals setzt auf das vollständige Jahr zurück. Jahreswechsel behalten die Quartalsmenge bei. Die Auswahl gilt für das Jahr des Von-Datums, auch bei historischen Jahren. Die Datumsfelder zeigen bei mehreren Quartalen die äußeren Grenzen; die Berichtsüberschrift nennt die tatsächlich ausgewählten Quartale. Bei Wechsel auf Monat, einzelnes Quartal, Jahr oder freie Datumswahl wird die bisherige Mehrfachauswahl durch diesen Zeitraum ersetzt.
- Sachbearbeiter bezieht sich auf `offers.created_by` und unterstützt Mehrfachauswahl (Strg / ⌘ am Desktop); ohne Auswahl werden alle Sachbearbeiter berücksichtigt. Mehrere Personen bilden eine ODER-Auswahl und erzeugen keine Mehrfachzählung. Kunde bleibt ein einzelner Filter auf `offers.customer_id` und schränkt diese Auswahl zusätzlich ein. Auswahlwerte umfassen auch inaktive Personen mit Angeboten. Ältere URLs mit einem einzelnen `created_by` bleiben kompatibel; neue Formulare senden `created_by[]`. Branchen- und Niederlassungsfilter sind nicht Bestandteil dieser Version.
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

## Angebote hinter einer Kennzahl öffnen

In „Kennzahlen je Kategorie“ sind alle positiven Anzahlen für „Erstellt“, „Versendet“ und die Status verlinkt. Beispiel: Seefracht / Erstellt / 2 öffnet die zwei zugeordneten Angebote; Tagespreisofferte / Storniert / 3 öffnet ausschließlich die drei stornierten Tagespreisangebote. Quoten und Nullwerte bleiben ohne Link.

Die Detailseite `/admin/offers/statistik/angebote` übernimmt den Hauptzeitraum, die ausgewählten Quartale, Sachbearbeiter und den Kundenfilter. Sie verwendet dieselbe Angebotsabfrage, Typ-Erkennung und Statusnormalisierung wie die Kennzahlen. Mehrere Blöcke derselben Kategorie erzeugen keine doppelten Einträge. „Versendet“ richtet sich weiterhin nach `sent_at`, nicht nach dem aktuellen Status. Versteckte Angebote und nicht gewählte Zwischenquartale bleiben ausgeschlossen.

Die Liste zeigt Angebotsnummer (ersatzweise ID), Titel, Kunde, Datum, Status und Sachbearbeiter; die Angebotsnummer führt nach `/admin/offers/show?id=…`. Sortierung: neuestes Angebotsdatum zuerst, anschließend ID absteigend. Maximal 50 Angebote je Seite. „Zurück zur Auswertung“ erhält die Filter und den Vergleichsmodus. Beide Rechte `offers.view` und `offers.analytics` gelten auch beim direkten Aufruf; Kategorien, Kennzahlen und Seitenzahlen werden validiert. Die Zahlen werden beim Öffnen neu ermittelt und können sich bei zwischenzeitlichen Angebotsänderungen unterscheiden.

Deployment: Statistikservice, Controller, Route, Kennzahlen- und Detailview sowie versioniertes CSS gemeinsam bereitstellen. Keine Migration und keine zusätzlichen Rechte.

## Angebote nach Kunde und Kategorie

Die Kundenliste zeigt für den Hauptzeitraum alphabetisch alle Kunden mit mindestens einem passenden Angebot. Spalten: eindeutige Gesamtzahl, Tagespreisofferte, Seefracht, Intermodal, Lagerlogistik und Allgemein / Straße. Die Summenzeile stimmt mit den übrigen Kennzahlen überein. Mehrfachtypen zählen in mehreren Kategoriespalten, aber nur einmal in „Gesamt“.

Alle gewählten Quartale, Sachbearbeiter und der Kundenfilter gelten unverändert. Kunden werden anhand ihrer ID zusammengefasst, nicht anhand ihres Namens. Ein fehlender Kundenstammsatz bleibt als „Kunde #ID (nicht verfügbar)“ erhalten; Angebote ohne Kunden-ID erscheinen unter „Ohne Kunde“. Die Liste bezieht sich bei aktivem Zeitraumvergleich ausdrücklich auf Hauptzeitraum A. Keine zusätzlichen Datenbankabfragen je Kunde, Rechte oder Schemaänderungen.

## Zeitraumvergleich

Im Filter „Vergleichen mit“ kann zusätzlich „Gleicher Zeitraum im Vorjahr“ oder „Freier Vergleichszeitraum“ gewählt werden. Beispiel: Q1/2026 wird automatisch mit 01.01.–31.03.2025 verglichen. Der Vorjahresmodus folgt Änderungen des Hauptzeitraums und übernimmt dieselbe Quartalsmenge, auch bei Lücken (Q1 + Q3/2026 gegen Q1 + Q3/2025). Freie Vergleichsdaten bleiben ein zusammenhängender, ausdrücklich gewählter Zeitraum. Beide Vergleichsarten übernehmen alle ausgewählten Sachbearbeiter. Kalender-Monatsenden werden im Vorjahr beibehalten, einschließlich Februar in Schaltjahren.

Beide Zeiträume verwenden dieselben Sachbearbeiter-/Kundenfilter, Kategorie- und Statusregeln. Die Vergleichsübersicht zeigt eindeutige Angebote und Kategorien mit Anzahl sowie Erfolgsquote nebeneinander. Aufklappbare Details zeigen sämtliche Statuszahlen, Versand und beide Quoten. Kategoriezuordnungen und Angebote mit mehreren Typen werden ebenfalls für beide Zeiträume ausgewiesen.

Veränderung = Hauptzeitraum A minus Vergleichszeitraum B. Relative Mengenänderung = (A − B) / B; bei B = 0 bleibt sie undefiniert („–“). Quotenänderungen erscheinen in Prozentpunkten, nicht als relative Prozentänderung. Ist eine Quote undefiniert, ist auch ihre Differenz undefiniert. Es erfolgt keine Normalisierung unterschiedlich langer Zeiträume. Beide Auswertungen verwenden den heutigen Status; spätere Entscheidungen verändern historische Vergleichsergebnisse.

Die bestehenden Diagramme bleiben auf Hauptzeitraum A bezogen; dessen Monatsverlauf zeigt weiterhin das vollständige Kalenderjahr. Der Vergleich kann über „Kein Vergleich“ deaktiviert werden. Ungültige Vergleichsdaten führen zu einer Validierungsmeldung statt einer Teilauswertung. Die Berechnung liegt im separaten `OfferTypeComparisonService`, die Darstellung in `reports/offer-type-comparison.php`; keine neuen Zugriffsrechte, externen Dienste oder Schemaänderungen.

## Excel-Downloads

„Excel exportieren“ an der Kundentabelle lädt den Hauptzeitraum als echte `.xlsx`-Datei herunter (`/admin/offers/statistik/kunden.xlsx`). Enthalten sind die angezeigten Kunden und Kategoriespalten mit eindeutigen Gesamtzahlen sowie eine Summenzeile mit Excel-SUM-Formeln und vorberechneten Werten.

„Excel exportieren (alle Treffer)“ in der Angebotsliste verwendet `/admin/offers/statistik/angebote.xlsx`. Exportiert werden **sämtliche** Angebote der Kategorie/Kennzahl, unabhängig von der aktuellen 50er-Seite, in derselben Reihenfolge und ohne doppelte Angebote. Enthalten sind Angebotsnummer, Titel, Kunde, Angebotsdatum, Gültig-bis-Datum, Status, Ablehnungsgrund, Sachbearbeiter und Kategorien.

Beide Downloads enthalten direkt nach dem Kunden die eigenen Spalten **PLZ** und **Ort** aus den aktuellen Kundenstammdaten. Fehlende Adressdaten bleiben leer; PLZ werden als Text ausgegeben, damit führende Nullen erhalten bleiben.

Beide Downloads übernehmen den Zeitraum, auch nicht zusammenhängende Quartale, alle gewählten Sachbearbeiter und den Kundenfilter. Zeitraum, Filter und Erstellungszeitpunkt (Europe/Vienna) stehen im Tabellenkopf. Zahlen sind numerisch, Angebotsdaten Excel-Datumswerte, Angebotsnummern und Freitext explizite Textzellen. Dadurch bleiben führende Nullen erhalten; fremde Inhalte werden nicht als Formeln ausgeführt. Die Überschriften sind fixiert und die Datenspalten filterbar. Die Dateien enthalten einen aktuellen Datenstand, keine Live-Verbindung zur Anwendung. Leere Ergebnisse erzeugen gültige Dateien mit Überschriften, bei der Kundentabelle zusätzlich Nullsummen.

Beide Routen verlangen Anmeldung sowie `offers.view` und `offers.analytics`. Ungültige Filter liefern 422 statt eines ungefilterten Downloads. Downloads werden mit `private, no-store` ausgeliefert. Benötigt wird die bereits für Office-Dateien vorgesehene PHP-Erweiterung `zip` / `ZipArchive` sowie Schreibzugriff auf das PHP-Tempverzeichnis. Temporäre Tabellen- und Archivdateien werden nach Fertigstellung, Fehlern und Auslieferung entfernt; es werden keine öffentlichen Exportdateien abgelegt. Die Excel-Zeilengrenze wird geprüft; bei Überschreitung müssen die Filter eingeschränkt werden.

Deployment umfasst `TabularXlsxExportService`, `OfferTypeExcelExportService`, den aktualisierten Statistikservice, Controller, beide Downloadrouten und die Kunden-/Detailviews. Die Angebotsliste und ihr Export teilen dieselbe Klassifizierung und Filterlogik. Keine Migration, neue Rolle, neue externe URL oder Node-Abhängigkeit im Serverbetrieb.

## Betrieb und Prüfung

Neue Klassen: `OfferTypeStatisticsController`, `OfferTypeStatisticsService`; View `reports/offer-types.php`; lokales CSS `offer-type-statistics.css`. Vier Diagrammtypen werden ohne JavaScript-Bibliothek oder externe Runtime-URLs als HTML/CSS/SVG ausgegeben. Tabellen liefern die exakten Werte auch ohne Diagramme. Auf kleinen Geräten sind die breiten Tabellen und das Zeitdiagramm innerhalb ihrer Container scrollbar.

Keine neue Migration, Cronaufgabe, Umgebungsvariable oder Rolle. Vorausgesetzt wird das aktuelle Anwendungsschema mit Angebotsbausteinen, Editor-Gruppen, `created_by`, `sent_at` und Ablehnungsgründen (unter anderem Migrationen 014 und 178). Berichtsanfragen lesen ausschließlich; fehlende Schemateile werden nicht während des Aufrufs angelegt. Deployment umfasst Controller, Service, View, Route, Navigation und CSS zusammen. Excel-Exporte für Kundentabelle und Angebotsliste sind enthalten; ein PDF-Export ist nicht Bestandteil dieser Version.

Regressionen:

```sh
php tests/offer_type_statistics_test.php
php tests/offer_type_comparison_test.php
php tests/offer_type_multi_selection_test.php
php tests/offer_type_customers_test.php
php tests/offer_type_details_test.php
php tests/offer_type_excel_export_test.php
php tests/commercial_status_analysis_test.php
php tests/router_declarative_permissions_test.php
php tests/monolith_growth_guard_test.php
php tools/check-class-imports.php
node tests/offer_type_statistics_browser_test.js
node tests/offer_type_excel_export_browser_test.js
```

Der Browsertest benötigt Playwright mit Chromium wie die bestehenden Browsertests. Er arbeitet ausschließlich mit einer lesegeschützten SQLite-Testdatenbank und lokal abgefangenen HTTP-Aufrufen, ohne Zugriff auf produktive Daten. Die Tests prüfen Mehrfachkategorien, deaktivierte/doppelte Blöcke, Quotennenner, Gründe, Datumsgrenzen, Filter, Berechtigungen, Escaping und mobile Darstellung.

Der Excel-Browsertest startet einen kurzlebigen PHP-Testserver auf Loopback mit isolierten SQLite-Daten. Er prüft echte Downloads einschließlich MIME-Typ, Dateiname, Cache-Header, Dateilänge, Zugriffsschutz und Vollständigkeit jenseits der ersten Ergebnisseite.

### Gültigkeitsdatum in der Angebotsliste

Die Detailansicht `/admin/offers/statistik/angebote` zeigt „Gültig bis“ aus `offers.valid_until` als eigene Spalte (TT.MM.JJJJ). Der Listenexport enthält den Wert als echte Excel-Datumszelle. Fehlende oder ungültige Altwerte, insbesondere `0000-00-00`, erscheinen als „–“ in der Webansicht und als leere Excel-Zelle. Die Zeitraumfilter beziehen sich weiterhin auf `offer_date`; Gültigkeitsdaten verändern keine Kennzahlen. Keine Migration erforderlich.
