# Gewichtsmatrix: „je weitere 100 kg“

Stand 13.10.2026: lokal geprüft, zum Nutzerupload im normalen Projektordner bereitgestellt. Kein Agenten-Upload und keine produktive Abnahme.

## Bestätigter Umfang und Bedienung

Nutzerentscheidung: **keine Berechnung**. Die gewichtsabhängige Matrix darf nach der letzten Gewichtsstaffel eine zusätzliche Zeile **je weitere 100 kg** mit einem eigenen Preis je Zone enthalten. Die Werte werden unverändert gespeichert und in Angebot/PDF dargestellt. Keine Addition zum letzten Staffelpreis, keine Multiplikation und keine neuen Gewichtsgrenzen.

Beim bestehenden Excel-/Textimport die Preisbasis „Gewichtsabhängige Frachtmatrix“ wählen. In der letzten Zeile links `je weitere 100 kg`, rechts die jeweiligen Zonenpreise eintragen. Groß-/Kleinschreibung, mehrere Leerzeichen, geschützte Leerzeichen und ein abschließender Punkt werden toleriert; gespeichert wird `je weitere 100 kg`. TSV, Semikolon und Markdown werden unterstützt. Es muss mindestens eine reguläre Gewichtsstaffel vorausgehen. Eine zweite Zusatzzeile, danach folgende Preiszeilen, fehlende/ungültige Preise oder überzählige Spalten verhindern den Import. Nullpreise sind gültig.

Für bereits vorhandene kundenspezifische Matrizen bleibt auch die bestehende Aktion „Neue Zeile ergänzen“ mit dieser Beschriftung nutzbar; die angelegte Zeile anschließend wie bisher mit Preisen füllen und speichern. Es wird keine neue Sonderaktion eingeführt. Vorhandene Angebote werden nicht automatisch ergänzt. Beim erneuten Gesamtimport gelten die bisherigen Ersetzungsbedingungen; zuvor kundenspezifisch geänderte Preise beachten.

## Upload und Rückweg

Genau drei Laufzeitdateien zusammenhängend hochladen, zuvor ihre aktuellen Serverfassungen sichern. Reihenfolge:

1. `app/Services/FreightMatrixImportService.php`
2. `app/Views/settings/tariff-matrix-preview.php`
3. `app/Services/FreightMatrixWeightParser.php`

Der Parser kommt zuletzt, damit die neue Zeile erst angeboten wird, wenn Speicherung und Vorschau bereit sind. Keine Migration, neue Abhängigkeit, Einstellung oder Aktivierung. Keine CSS-/JS-Änderung; keine neue Asset-Version nötig. Nach vollständigem Nutzerupload normal neu laden. Geöffnete alte Formulare und Gewichtsmatrizen ohne Zusatzzeile behalten den bestehenden Vertrag.

Uploadliste mit SHA-256: `matrix-gewicht-weitere-100kg-upload.json`. Tests, Nachweise und Handbuch sind keine Server-Laufzeitdateien. Kein pauschaler Projektupload, da parallele Auftragspakete im Projekt liegen.

Rückweg: die drei gesicherten Dateien zusammenhängend wiederherstellen; keine Datenbank zurückspielen. Schon importierte Zusatzzeilen bleiben im bestehenden Format darstellbar und bearbeitbar. Nach Rücknahme unterstützt der alte Parser die Zusatzzeile bei einem erneuten Import nicht mehr.

## Umsetzung und Prüfungen

- Entwicklung und synthetische Prüfungen außerhalb des Uploadordners. Betroffene Laufzeitdateien sowie Angebots-Speicher-/Anzeige-/PDF-Wege vor Eingriff und vor Übergabe ausschließlich lesend per SFTP verglichen. Ausgangsstand identisch. Vor Bereitstellung blieb der Serverstand der drei Uploaddateien identisch. Parallel lokal bereitgestellte Importfehler-Rückmeldungen in `OfferFreightSaveService`, `OfferFreightImportFeedback` und Angebotsansicht wurden nur in den isolierten Testkontext übernommen; Speicher- und Browserprüfung gegen den gemeinsamen Stand wiederholt. Dieses Paket überschreibt diese Dateien nicht.
- Parser: 21 bestehende Staffeln / 105 Preise unverändert, plus eine Zusatzzeile / fünf Preise; TSV, Semikolon, Markdown, Schreibweisen, Nullpreis, Reihenfolge, Duplikate, ungültige Werte und überzählige Spalten.
- Isolierte MariaDB ohne Netzwerk/Events: echte Angebotsimporte und Snapshot-Speicherung, insgesamt 110 unveränderte Preise; wiederholter Import; zentrale Aktualisierung/Ersetzung; eine andere Zeile ohne Gewichtsgrenzen wird nicht überschrieben. Ungültige Zusatzzeilen schreiben keine Daten; Nachbarangebot/-baustein bleibt unverändert. Synthetische Datenbanken nach Test entfernt.
- Bestehende Importregressionen: Preisbasisauswahl, Europaletten/EWP, Paketgewichte, Palettenstaffeln; PHP-Syntax und Grafikscanner. Scanner: 468 bestehende Signale insgesamt, kein Treffer in der geänderten Vorschau; keine pauschale Designkonformitätsaussage.
- Vorhandene Angebots- und Vorschau-Views mit synthetischen Browserhüllen bei 1440 und 390 px geprüft. 105 bestehende Werte verglichen, fünf Zusatzpreise einschließlich 0,00, editierbare Preise, letzte Zeile, horizontales Scrollen und Rücksprung genau einmal im gemeinsamen Kopf. Bestehende Importbrowserregression zusätzlich ausgeführt.
- Gemeinsames Muster: vorhandene Matrixtabelle und Vorschau, vorhandenes `page_back_action()`; keine Änderung von Navigation, Layout oder Komponenten. Richtlinien `_docs/grafik-und-designregeln.md`, Abschnitte „Seitenstruktur“, „Tabellen“ und „Formulare“, vorab geprüft. In der mobilen Angebotsmatrix kürzt das bestehende schmale Beschriftungsfeld Texte mit Ellipse; vollständiger Wert bleibt im Feld und `title`. Diese bestehende Darstellung wurde nicht umgestaltet. Die Vorschau zeigt die Beschriftung vollständig mit Zeilenumbruch.
- HTML/mPDF sowie tatsächlicher nativer OfferPdfService-Pfad: Zusatzzeile am Ende, alle fünf Preise unverändert einschließlich 0,00; gerenderte Seiten visuell geprüft. Bestehende PDF-Renderer und Formatierungen unverändert; HTML-Zellen verwenden weiterhin `pdf-table-numeric`.
- Nachweise: `_docs/pruefnachweise/matrix-gewicht-weitere-100kg/`. Tests: `freight_matrix_weight_import_test.php`, `offer_freight_weight_import_test.php`, `freight_matrix_weight_additional_browser_test.js`, `freight_matrix_weight_additional_pdf_test.php`; neue synthetische Fixture und Browserhülle unter `tests/`.

## Sicherheitsbezug / NIS2

Im Umfang relevant: Preis-/Datenintegrität, strikte Eingabeprüfung, sichere Wartung, Wirksamkeitsnachweise und rücknehmbare Bereitstellung. Zusatzzeile über vorhandene parametrisierte SQL-Speicherung; eigener Beschriftungsvergleich bei aktualisierendem Import schützt andere unbeschränkte Zeilen. Vorhandene Ausgabe-Escapes bleiben erhalten. Keine neuen Endpunkte, Abhängigkeiten, Secrets, externen Runtime-URLs oder Hintergrundaktionen. Authentifizierung einschließlich Geräte-/MFA-Regeln, CSRF, Sysadmin-/Mandantenberechtigungen, Audit- und Transaktionswege unverändert. Keine neue umfassende Rollen-/Mandantenprüfung oder Sicherheitszertifizierung behauptet.

Offizielle Grundlage: [Richtlinie (EU) 2022/2555, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Nationale Regelung am 13.10.2026 im [RIS: NISG 2026, insbesondere §§ 24–28, 31–35 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) geprüft. § 51 regelt Inkrafttreten nach neun Monaten ab Kundmachung zum folgenden Monatsersten und besondere Übergänge für CSIRTs/Prüfstellen. Unternehmensbezogene Betroffenheit und Meldeprozesse bleiben organisatorisch gemäß `_manual/07-sicherheit-und-notfall.md` zu klären; dieses begrenzte Importpaket ändert diese Einordnung nicht und behauptet keine NIS2-Konformität.

## Offene Abnahme

**Bereitgestellt, noch nicht hochgeladen oder produktiv abgenommen.** Nach Nutzerupload im Zielsystem normal neu laden und Vorschau, gespeicherte letzte Matrixzeile und PDF lesend auf Desktop/Mobil prüfen. Abschlusskriterium: Beschriftung und eingegebene Preise unverändert, vorhandene Staffeln erhalten. Produktive Schreibtests nur mit konkret autorisiertem Testfall. Browserhüllen ersetzen keine angemeldete Zielsystemprüfung. Versand, Freigabe und öffentliche Kundenlinks wurden nicht verändert und in diesem Paket nicht erneut produktiv geprüft.
