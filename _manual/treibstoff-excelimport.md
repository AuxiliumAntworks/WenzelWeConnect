# Tabellenimport für Treibstoffzuschläge

Stand 14.10.2026: lokal geprüft, zum Nutzerupload im Projektordner bereitgestellt. Nicht hochgeladen und nicht produktiv abgenommen.

## Umfang und Bedienung

In der bestehenden Angebotsbausteinbearbeitung für `surcharge.fuel` steht der gleiche Importablauf wie bei LVS/SVS zur Verfügung: Tabelle in „Staffel-Zeilen“ einfügen oder „Excel-Tabelle einfügen“ wählen, Vorschau prüfen, „Staffel übernehmen“ und anschließend eine vorhandene Speicheraktion verwenden. Die Übernahme ersetzt die bisherigen Staffelwerte im offenen Formular. Abbrechen und fehlerhafte Eingaben erhalten die bisherigen Werte. Eine offene Vorschau wird vor dem Speichern abgefangen.

Drei Spalten: Dieselpreis von, bis, Zuschlag in %. Excel-Tabulatoren, kopierte Textzeilen mit Euro/Prozent und Pipe-/Markdown-Tabellen werden erkannt. Eine optionale Excel-Kopfzeile wird nur bei aktiviertem Schalter übernommen. Eigene vorhandene Überschriften bleiben erhalten; die alte Standardkombination „Dieselpreis-Bereich | Zuschlag | Hinweis“ wird für den dreispaltigen Import durch „Dieselpreise von | bis | Aufschlag“ ersetzt. Leere Tabellenzeilen entfallen. Die Schlusszeile „je weitere …“ wird als Hinweis mit zwei leeren Zellen gespeichert und in der Vorschau ausdrücklich als Hinweis angezeigt. Preise und Prozente werden nicht umgerechnet, Intervalle nicht neu berechnet. Die vorhandene PDF-Ausgabe unterstützt diese Hinweiszeile bereits; keine PDF-Layoutänderung.

Der konkrete Auftrag mit 14 Preisstaffeln von 1,925–1,965 € / 0% bis 2,458–2,498 € / 2,60% sowie „je weitere 0,04 €: jeweils + 0,2% Zuschlag“ ist als Regression hinterlegt. Das produktive Angebot 707 / Baustein 9791 wurde ausschließlich lesend aufgenommen und nicht verändert. Beim ersten Aufruf war die eingefügte Tabelle zu Dreiergruppen vollständiger Preiszeilen zusammengezogen. Bestehende falsch gespeicherte Tabellen werden nicht automatisch umgeschrieben; nach dem Upload kann die Quelltabelle neu eingefügt und geprüft gespeichert werden.

Nutzerfreigabe 14.10.2026: Das strukturierte Tabellen-Einfügefeld darf wie LVS/SVS ohne Texteditor und Variablenauswahl bleiben. Diese Ausnahme betrifft ausschließlich den Treibstoffimport. Einleit-/Ausleittext und ihre Editoren bleiben unverändert.

## Technik, Sicherheit und Betrieb

Vier Laufzeitdateien, keine neue Route, keine Migration, keine neue Berechtigung und kein externer Dienst. Gemeinsame Import-View und vorhandene Komponenten `wc-stack`, `wc-switch`, `wc-section`, `wc-table--responsive`, `w-actions` und Buttons; keine neue CSS-Datei. `page_back_action()` und die sechs Speicheraktionen bleiben erhalten. Beide JavaScript-URLs verwenden SHA-256-Inhaltsversionen.

Die vorhandene TSV-Auswertung und Vorschau werden wiederverwendet. Der neue Parser ist ein abgegrenztes Frontend-Asset. Import und Vorschau erfolgen im Browser; die Zwischenablage wird nur bei einer Einfügeaktion gelesen. Vorschauwerte werden über `textContent` ausgegeben. Grenzen: 1 Million Quellzeichen, höchstens 2.000 Datenzeilen einschließlich Schlusszeile, 20.000 UTF-8-Bytes je Zelle und 2 MiB strukturierte Tabelle. Ungültige Spalten/Preis-/Prozentwerte werden vor Übernahme angezeigt. Diese Importprüfung verändert keine fachlichen Bedingungen des bestehenden manuellen Speicherwegs.

Speicherung weiterhin über die bestehenden Felder und `OfferBlockEditSaveService`. Anmeldung, Geräteprüfung, aktuelle Berechtigungen einschließlich globalem Sysadmin, Mandantenkontext, CSRF und fachliche Zustandsprüfungen bleiben am vorhandenen Serverpfad. Keine neue Zugriffsstelle; keine Änderungen an Rollen oder Authentifizierung. Die Importtests ersetzen keine vollständige produktive Rechteabnahme.

NIS2: sichere Entwicklung, Eingabegrenzen, Inhaltsausgabe ohne HTML-Ausführung, Abhängigkeitsvermeidung und rücknehmbare Auslieferung gemäß [Richtlinie (EU) 2022/2555, Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) berücksichtigt. Für Österreich wurden das [NISG 2026](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065&ShowPrintPreview=True) und [§ 51 zu Inkrafttreten und Übergangsbestimmungen](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) geprüft (Hauptbestimmungen seit 01.10.2026). Die konkrete organisatorische Betroffenheit und Meldeverantwortung bleiben gemäß `07-sicherheit-und-notfall.md` beim Betreiber; diese technische Importergänzung trifft dazu keine neue Entscheidung und behauptet keine NIS2-Konformität. Neue Secrets, Logs, Versandwege oder Laufzeitabhängigkeiten entstehen nicht.

## Prüfungen

- Produktive Desktopansicht lesend aufgenommen; Rücksprung im gemeinsamen Kopf und bestehende Speicher-/Nebenfelder bestätigt. Die drei geänderten bestehenden Laufzeitdateien über SFTP ausschließlich heruntergeladen: jeweils identisch zum lokalen Ausgangsstand. Kein produktiver POST, Upload oder Versand.
- Node-Regression: alle 14 Preiszeilen und Hinweis exakt, Excel/TSV, Text, Markdown, Pipe-Format, Kopfzeile, Leerzeilen, zitierte Zellen, Euro/Dezimalkomma, Fehlformate und Größenlimits.
- PHP/SQLite: bestehender Formularparser, Speicherung/Wiederladen, erneute Bearbeitung, Zusatzinfos und beide vorhandenen HTML-PDF-Ausgabepfade. 14 Preiszeilen plus separate Hinweiszeile erhalten. Der Legacy-PDF-Pfad fasst wie bisher mehrfache Leerzeichen zusammen; gespeicherte Werte bleiben erhalten.
- Bestehende LVS/SVS-Parser-/Speicherregression und Treibstoff-Hinweisregression bestanden. Bestehender Test des echten Baustein-Speicherdienstes mit SQLite, Status und Rücknavigation bestanden.
- Lokale Firefox-Prüfung bei 1440 und 390 Pixeln: Einfügen, Vorschau, vorherige Werte bis zur Übernahme erhalten, Übernahme, Abbruch, Fehlermeldung und Schutz vor Speichern einer offenen Vorschau. Desktop mit allen 14 Preiszeilen; mobile Vorschau mit beschrifteten Einzelwerten und gesondertem Hinweis. Kopf-Rücksprung, Folgefelder und Speicherleiste kontrolliert. Einleit-/Ausleittexteditoren sind in der lokalen Fixture vereinfachte Textfelder; ihre unveränderte Integration wurde nicht neu abgenommen.
- PHP-/JS-Syntax bestanden. Grafik-Check Exit 0, 468 bestehende Risikosignale; keine neuen CSS-Regeln oder Designsignale durch die Importänderung.

Reproduzierbar ohne Produktivdaten:

```sh
node tests/offer_fuel_import_test.js /private/tmp/fuel-import-cases.json
php tests/offer_fuel_import_storage_test.php /private/tmp/fuel-import-cases.json
node tests/offer_insurance_import_test.js /private/tmp/insurance-import-cases.json
php tests/offer_insurance_import_storage_test.php /private/tmp/insurance-import-cases.json
php tests/offer_fuel_note_pdf_test.php
php tests/offer_block_previous_save_test.php
```

## Upload, Rückweg und offene Abnahme

Exakte Dateiliste und Prüfsummen: `treibstoff-excelimport-upload.json`. Nur diese vier Laufzeitdateien übertragen, zuerst beide JavaScript-Dateien, dann die gemeinsame Import-View, zuletzt `block-edit.php`. Vorherigen Stand dieser vier Pfade sichern. Tests und lokale Prüfrouter nicht auf den Server hochladen. Keine Migration, Konfigurationsänderung oder neue Aktivierungsfreigabe; der Import erscheint mit der neuen View. Bereits offene Formulare verwenden ihren bisherigen Stand bis zum Neuladen und behalten den bisherigen Speicherweg.

Rückweg: zuerst die vorherige `block-edit.php`, dann vorherige Import-View und gemeinsames JavaScript wiederherstellen. Das neue unreferenzierte Asset darf verbleiben. Keine Datenbankrücksicherung; bereits gespeicherte Importdaten verwenden das bestehende Format.

Offene Arbeitsliste:

- **Nutzerupload offen.** Abschluss: die vier Dateien in angegebener Reihenfolge übertragen.
- **Zielsystemprüfung offen.** Abschluss: normal neu laden, beide versionierten Assets und initialisierte Komponenten prüfen; Desktop/Mobil einschließlich Kopf-Rücksprung, Vorschau/Übernahme/Abbruch visuell abnehmen.
- **Produktives Speichern/Wiederladen/PDF offen.** Abschluss nur an einem ausdrücklich autorisierten Testangebot. Keine produktive Teständerung am verlinkten operativen Angebot. Die tatsächliche PDF-Darstellung nach Upload ist noch nicht visuell abgenommen.
