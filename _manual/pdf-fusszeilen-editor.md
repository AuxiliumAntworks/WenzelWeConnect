# Angebots-PDF: mehrzeilige Fußzeile mit Editor.js

Stand 09.10.2026: lokal geprüft und zum Nutzerupload vorbereitet. Kein Upload, keine produktive Aktivierung oder Abnahme durch Codex.

## Bedienung und Umfang

Unter `/system/settings/design?scope=1` im Bereich **PDF-Ausgabe → PDF-Fußzeile → Linker Fußzeilentext** steht der vorhandene Editor.js mit der gemeinsamen Variablenauswahl bereit. `Enter` erzeugt einen Absatz, `Shift+Enter` einen Zeilenumbruch. Angebotsnummer, Kundenname und Angebotsdatum lassen sich einfügen. Bestehende einfache/doppelte Klammern und deutsche Variablennamen bleiben unterstützt. Bereits eingegebene `<br>` werden als Zeilenumbruch übernommen. Die bisherige Grenze von 3000 Textzeichen bleibt bestehen; Editor-Metadaten werden gesondert berücksichtigt.

Eigene Werte, Grundwertvererbung, Lesen/Schreiben, signierte Formulare, Versionsprüfung, SYSADMIN und Rollenentzug bleiben im vorhandenen Einstellungsweg. Der Fußzeilentext wird bei aktivierten Designparametern aus dem zum Angebot gehörenden Mandantenprofil gelesen; ohne aktivierte Designparameter bleibt der bisherige Einstellungsweg bestehen. Diese Anbindung betrifft gezielt den Fußzeilentext. Andere bisher nur für Vorschauen verwendete PDF-Designparameter werden dadurch nicht pauschal aktiviert.

mPDF übernimmt sichere Textformatierung und reserviert den erforderlichen unteren Rand. Die native Ersatzausgabe übernimmt den mehrzeiligen Klartext mit Platzreservierung. Lange Wörter werden umgebrochen; ein leerer linker Text lässt die Seitenzählung bestehen. Neue interne PDF-Datenstände halten die verwendete Fußzeile fest. Bestehende Datenstände behalten ihre bisherige Textinterpretation; archivierte PDF-Dateien werden nicht geändert.

Verwendete gemeinsame Muster: Editor.js, EditorVariableCatalogService, Editor-Variablendialog, `wc-form-grid`/`wc-field` in den bisherigen 2/3- und 1/3-Proportionen und vorhandene Vererbungssteuerung. Mobil eine Spalte. Seitenkopf, Navigation und Speichern bleiben an ihren bisherigen Stellen. Die Rücksprungaktion kommt weiterhin aus der gemeinsamen `SettingsNavigation` im Seitenkopf; es wurde keine zweite Aktion ergänzt.

## Bereitstellung

Die **19 Laufzeitdateien** in `pdf-fusszeilen-editor-upload.json` zusammen an ihren gleichnamigen Projektpfaden hochladen. Neue Services sind enthalten. Keine Datenbankmigration, keine zusätzliche Bibliothek und keine neue externe Runtime-URL erforderlich. Der schon vorhandene Betriebsstatus `TENANT_DESIGN_PARAMETERS` wird nicht verändert. Es werden weder Angebote noch Versand-/Freigabestände migriert.

Die drei betroffenen CSS-/JS-Dateien werden mit Inhalts-Hash eingebunden. Nach normalem Neuladen müssen die geänderten URLs und der initialisierte Editor ankommen. Tests und diese Dokumentation sind ebenfalls im Projektordner bereitgestellt, gehören aber nicht zum Laufzeit-Upload.

Vor der Entwicklung und unmittelbar vor Bereitstellung wurden die 17 bestehenden Laufzeitdateien ausschließlich lesend vom Server abgeglichen: identisch zum lokalen Ausgangsstand. Die Entwicklung und alle Schreibtests liefen außerhalb des Uploadordners. Vorhandene parallele Änderungen wurden bei der Übernahme anhand des ursprünglichen Dateistands geprüft und erhalten.

## Lokale Prüfungen

- MariaDB 10.11, separate synthetische Datenbank, ausschließlich lokaler Socket: Speichern/Wiederladen von Editorinhalt, Grundwert/Override/Rückkehr zur Vererbung, Mandantengrenzen, historische Erfassung, SYSADMIN ohne Einzelgrant, gesperrter Benutzer, fehlendes Schreibrecht, Rollenentzug sowie bestehende Transaktions-, Formularsignatur-, CSRF- und Konfliktprüfungen.
- Browser mit synthetischen Daten: Desktop 1800 px und Mobil 390 px, befüllter/leerer Editor, Variablenauswahl und tatsächliches Einfügen, Zeilen/Absätze, Speichern und Wiederladen, Umschalten auf Grundwert und zurück, Nur-Lese-Ansicht, Längenfehler mit erhaltener Eingabe. Label- und Eingabeoberkanten am Desktop exakt fluchtend; keine horizontale Seitenüberbreite. Geänderte Asset-Hashes nach normalem Neuladen nachgewiesen. Rücksprung im gemeinsamen Kopf lokal Desktop/Mobil sowie produktiver Desktop-Ausgangsstand kontrolliert. Produktive Mobilansicht nicht zuverlässig emuliert.
- Browser-PDF-Musterseite: gespeicherter mehrzeiliger Text mit aufgelösten Variablen statt Editor-JSON.
- PHP-Regressionen: `pdf_footer_template_test.php`, `offer_pdf_document_service_test.php`, `offer_pdf_settings_service_test.php`, `offer_pdf_generation_service_test.php`, `offer_pdf_generation_renderer_test.php`, `tenant_offer_pdf_layout_test.php` und neun Varianten von `tenant_offer_pdf_settings_parity_test.php`.
- `python3 tests/pdf_footer_render_check.py`: zehn synthetische Dokumente (einzeilig, zweizeilig, lange mehrzeilige Hinweise, 200 Zeichen ohne Leerzeichen, leere linke Fußzeile; jeweils mPDF und native Ausgabe). Alle 120 Inhaltszeilen erhalten, Seitenzählung vorhanden, keine vertikale Abschneidung oder Überlagerung. Vier bzw. fünf Seiten. Repräsentative tatsächliche PDF-Seiten mit Poppler gerendert und visuell geprüft, einschließlich Deckblatt und Folgeseite mit langer Fußzeile.
- PHP-Syntax und JavaScript-Syntax des endgültigen Pakets. Vorbestehende PHP-8.5-Deprecation für den nullable Parameter in `SimplePdf::text` unverändert; Tests erfolgreich. Die bekannten negativen PDF-Testfälle protokollieren absichtlich fehlende synthetische Kontakte/unlesbares Testbriefpapier.

Synthetische PDFs und Ausgangsdateien zur Nachprüfung liegen unter `/private/tmp/weconnect-pdf-footer-20261009/`. Tests lesen keine produktiven Daten und lösen keinen Versand aus.

## Offene Abnahme und Rückweg

1. **Nutzerupload offen:** zusammengehörige Dateien laut Manifest übertragen.
2. **Zielsystemprüfung offen:** nach Upload normalen Seitenaufruf, Asset-Versionen, Editor/Vererbung Desktop/Mobil und einen ausdrücklich freigegebenen PDF-Testfall prüfen. Keine ungefragte Änderung eines operativen Angebots. Erst danach produktiv abgenommen.
3. **Rückweg:** Server-Ausgangsdateien sind in der isolierten Arbeitskopie gesichert. Vor neu gespeicherten Editorwerten ist ein vollständiger Dateirücksprung möglich. Nach Editor-Speicherungen versteht der alte Renderer die JSON-Werte nicht: ein reiner Dateirücksprung ist dann kein kompatibler Rückweg. Für einen gezielten Rückbau die dann aktuellen Einstellungswerte mit `PdfFooterTemplateService::plain()` in Klartext überführen und prüfen; für bereits erfasste neue PDF-Datenstände muss der formatkompatible Renderer erhalten bleiben. Erfasste bzw. signierte Datenstände nicht nachträglich umschreiben. Kein pauschales Datenbank- oder Profil-Restore; zwischenzeitliche Änderungen erhalten. Archivierte PDFs bleiben bestehen.
