# Excel-Import für Versicherungsstaffeln

Stand: 08.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Upload, Aktivierung durch Auslieferung und produktive Abnahme stehen noch aus.

## Umfang und Bedienung

Gilt für die bestehenden Angebotsbausteine LVS-Versicherung und SVS-Versicherung in `/system/offers/block-edit/`. Andere Staffelbausteine und zentrale Versicherungskataloge bleiben unverändert.

1. Zwei oder drei Spalten in Excel kopieren.
2. Falls die erste kopierte Zeile Spaltenüberschriften enthält, „Erste Excel-Zeile enthält Überschriften“ aktivieren. Mehrzeilige Überschriften innerhalb einer Excel-Zelle werden unterstützt; mehrere getrennte Kopfzeilen werden nicht automatisch zusammengeführt.
3. „Excel-Tabelle einfügen“ wählen oder direkt im vorhandenen Feld „Staffel-Zeilen“ einfügen. Ohne Zugriff auf die Zwischenablage steht das normale Einfügen mit Strg+V/⌘V zur Verfügung.
4. Die Importvorschau prüfen und „Staffel übernehmen“ wählen. Dies ersetzt nur die Staffel-Zeilen und Überschriften im offenen Formular. „Abbrechen“ erhält die vorherigen Formularwerte.
5. Über die bestehende Speicherleiste speichern. Eine offene Importvorschau wird vor dem Speichern gemeldet.

Eurozeichen, Dezimalkommas, Werte wie „auf Anfrage“, Nullwerte und leere Zellen bleiben erhalten. Vollständig leere Zeilen werden ausgelassen. Zeilenumbrüche innerhalb einer Excel-Zelle werden für das vorhandene Zeilenformat zu Leerzeichen. Zwei Spalten erzeugen zwei PDF-Spalten, drei entsprechend drei. Ohne mitkopierte Überschriften bleiben die vorhandenen Überschriften bis zur erkannten Spaltenanzahl erhalten; eine fehlende Überschrift wird neutral mit „Spalte 3“ ergänzt und kann vor dem Speichern geändert werden.

Ungleich lange Tabellenzeilen, andere Spaltenanzahlen, unvollständige Anführungszeichen, Zellen mit dem reservierten `|` und zu große Eingaben werden vor Übernahme abgewiesen. Maximal 2.000 Datenzeilen, 1 Million Quellzeichen, 20.000 UTF-8-Bytes je Zelle und 2 MiB strukturierte Tabellendaten. Der Import rechnet keine Preise um und liest keine Tarifstammdaten nach.

Nutzerentscheidung vom 08.10.2026: Das vorhandene Feld „Staffel-Zeilen“ bleibt für diesen Excel-Import bewusst ein reines Tabellen-Einfügefeld ohne Texteditor und Variablenauswahl. Einleit- und Ausleittext behalten die vorhandenen Editoren.

## Technik und Bestandsschutz

- Drei Laufzeitdateien; keine neue Route, keine Server-Schreibschnittstelle, keine Datenbankmigration und keine neue Betriebsfreigabe.
- Verarbeitung und Vorschau im Browser; die Zwischenablage wird nur nach Einfügeaktion gelesen. Kein externer Dienst.
- Speicherung weiterhin über die vorhandenen `scale_rows_text`-/`scale_headers_text`-Felder und `OfferBlockEditSaveService`. Rechte, Mandantenkontext, Sperren, CSRF, Status und Speicheraktionen bleiben in diesem bestehenden Weg.
- Vorhandene Einträge werden erst bei „Staffel übernehmen“ im Formular ersetzt und erst beim normalen Speichern persistiert. Historische Angebote und gespeicherte PDFs werden nicht geändert.
- LVS-/SVS-Verbotsstatus blendet auch den Import aus; die bestehenden Sicherungs-/Wiederherstellungsregeln bleiben wirksam.
- Bestehende Komponenten: `wc-section`, `wc-stack`, `wc-switch`, `w-actions`, `wc-table--responsive` und gemeinsame Buttons. Mobil erscheinen Vorschauzeilen als beschriftete Einzelwerte. Keine neuen CSS-Regeln. Gemeinsamer Seitenkopf mit `page_back_action()` bleibt erhalten.
- JavaScript-URL mit SHA-256-Inhaltsversion, kein erforderlicher Hard-Reload.

## Upload und Rückweg

Die exakte Liste mit Prüfsummen steht in `versicherungs-excelimport-upload.json`. Laufzeitdateien in dieser Reihenfolge übertragen:

1. `public/assets/admin/offer-insurance-import.js`
2. `app/Views/offers/insurance-import.php`
3. `app/Views/offers/block-edit.php`

Die beiden neuen Dateien zuerst vollständig bereitstellen, danach die geänderte Hauptview. Keine pauschale Ordnerübertragung parallel geänderter Dateien. Vorherige Hauptview sichern. Für einen Rückweg ausschließlich die gesicherte Hauptview zurücknehmen; neue Dateien dürfen unreferenziert verbleiben. Kein Datenbank-Restore: importierte Staffeln nutzen das bisherige Datenformat und bleiben kompatibel.

## Prüfstand

- Betroffene Serverdateien vor Entwicklung und vor Bereitstellung lesend abgeglichen. Produktionsansicht des verlinkten LVS-Bausteins auf Desktop und Mobil aufgenommen; kein produktiver Test-POST.
- JavaScript-Tests: zwei/drei Spalten, Überschriften, CRLF, Euro/Komma, Nullwerte, Leerzellen, zitierte Zellen, mehrzeilige Zelltexte, Anführungszeichen, Größenlimits und Fehlformate.
- Integration: vorhandener PHP-Formularparser, isoliertes SQLite-Speichern/Wiederladen, Editor-Roundtrip, LVS-/SVS-Verbotsstatus und beide HTML-PDF-Ausgabewege. Dies ist keine vollständige Produktiv-HTTP-/Rechteprüfung; die Schreiblogik wurde nicht geändert.
- mPDF mit vorhandener Tabellen-View und PDF-Styles für zwei und drei Spalten erzeugt, beide Seiten gerendert und visuell geprüft. Kein vollständiges operatives Angebot erzeugt oder versendet.
- Lokale Browserprüfung bei 1440 und 390 Pixeln: gesamter betroffener Formularbereich, Importbutton/Einfügen, optionale Überschriften, lange Namen, Leerzellen, Vorschau, Übernahme, Abbruch, fehlerhafte Spalten, offene Vorschau beim Speichern und LVS-/SVS-Schalter. Gemeinsame responsive Tabellenkomponente ohne horizontalen Überlauf. Unveränderte Einleit-/Ausleittexteditoren wurden in der lokalen Fixture als Textfelder dargestellt; deren Editorintegration ist nicht Gegenstand dieser Änderung.
- Bestehende Regressionen: Header-Rücksprung und fünf Speicheraktionen, Prioritätslayout, Editorregistrierung und SVS-Verbotskunde bestanden. Grafik-Check: bestehende Risikosignale, keine Treffer in den neuen Importdateien.

Reproduzierbare Fachtests (ausschließlich lokal):

```sh
node tests/offer_insurance_import_test.js /private/tmp/insurance-import-cases.json
php tests/offer_insurance_import_storage_test.php /private/tmp/insurance-import-cases.json
php tests/offer_insurance_import_pdf_test.php /private/tmp/insurance-import-cases.json /private/tmp/insurance-import-test.pdf
```

## Offene Abnahme nach Nutzerupload

Status: offen. Abschlusskriterien: normal neu laden, aktuelle Asset-URL und initialisierte Importfunktion kontrollieren; tatsächliche Desktop-/Mobilansicht einschließlich Kopf-Rücksprung prüfen. Produktives Speichern/Wiederladen und Angebots-PDF nur an einem ausdrücklich autorisierten Testangebot prüfen. Das verlinkte Angebot wurde nicht als Test verändert. Bis dahin keine produktive Fertigmeldung.
