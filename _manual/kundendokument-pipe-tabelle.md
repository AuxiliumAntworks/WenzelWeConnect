# Kundendokument: einfache Tabelle mit „|“ und Spaltenbreite

Stand 26.11.2026: lokal geprüft und im Projektordner für den Nutzerupload bereitgestellt. Nicht hochgeladen, nicht produktiv abgenommen.

## Auftrag und Entscheidungen (Nutzer, 26.11.2026)

- „Dokument schreiben“ im Kunden (Jodit-Brieftexteditor, `/system/documents/edit`): einfache Tabelle über „|“ als Spaltentrenner, im PDF ohne Linien.
- Alle Mandanten: gemeinsamer Code `CustomerDocumentService::pipeRowsToTables()`, den die Brief-PDF-Erzeugung `letterPdfBinary()` für Wenzel und alle Mandanten verwendet. Es gibt keine mandantenbezogene Einstellung.
- Spaltenbreite steuerbar über eine eigene Zeile direkt vor den „|“-Zeilen: `[70mm|50mm]` oder `[40%|60%]`. Prozent beziehen sich auf die Textbreite zwischen den eingestellten Rändern. Die Zeile wird nicht gedruckt.
- Ohne Breitenzeile gilt die bisherige Breitenschätzung unverändert.
- Grenzfälle werden angepasst: Ist die Summe zu breit, wird proportional auf die Textbreite verkleinert. Spalten ohne Wert teilen sich die Restbreite (mindestens 12 mm), überzählige Werte entfallen. mm und % dürfen gemischt werden, Dezimalkomma ist erlaubt.
- Manueller Seitenumbruch: Die vorhandene Variable „Seitenumbruch“ (`{document.page_break}`) in der Variablenauswahl reicht; es gibt keinen neuen Button. Sie wurde lokal geprüft und funktioniert auch in Absätzen mit Blocksatz.

## Ursache (belegt)

Die „|“-Umwandlung gab es bereits. Sie erkannte aber nur Absätze ohne Attribut (`<p>`) mit einer Zeile je Absatz. Jodit speichert ausgerichtete Absätze als `<p style="text-align:justify">`, und Umschalt+Enter erzeugt `<br>`. Nach dem „|“ entsteht oft `&nbsp;`. Das Dokument 42 (lesend geprüft, Stand 26.11.2026 11:39) blieb deshalb unverändert Text mit sichtbaren Strichen.

## Verhalten neu

- Eine Zeile ist ein Absatz oder ein durch `<br>` getrennter Teil davon, auch mit Textausrichtung. Aufeinanderfolgende „|“-Zeilen bilden eine Tabelle. Übrige Zeilen desselben Absatzes bleiben Absätze mit ihrer Ausrichtung.
- Ein führendes `&nbsp;` in einer Zelle wird entfernt. Ein „|“ innerhalb von HTML-Tags (z. B. in Linkzielen) trennt nicht.
- Bei Formatierung über einen `<br>` hinweg (z. B. fett über zwei Zeilen) wird nicht geteilt; dann gilt das bisherige Verhalten.
- Eine Breitenzeile ohne direkt folgende „|“-Zeile bleibt als Text sichtbar, damit eine Fehleingabe auffällt. Eine neue Breitenzeile beginnt eine neue Tabelle.
- Die Spaltenbreite enthält den vorhandenen Innenabstand von 8 mm rechts (außer in der letzten Spalte).
- Der Editor selbst ist unverändert (Werkzeugleiste, Formular, Design). Im Editor stehen weiter Striche und Breitenzeile als Text.

## Bestandsschutz

Brief-PDFs werden bei jedem Abruf aus `body_html` neu erzeugt. Produktiv enthalten nur die Dokumente 2 (freigegeben) und 42 (Entwurf) ein „|“ (lesende Abfrage 26.11.2026). Bei Dokument 2 ist die Tabellen-HTML alt/neu bytegleich (Vergleich der Funktionen am echten Brieftext, nur lokal). Dokument 42 wird wie beauftragt zur Tabelle. Keine Datenbankänderung, keine Migration.

## Prüfungen

- `php -l`, `composer check` bestanden.
- `tests/customer_document_pipe_table_test.php` (neu): bisherige `<p>`-Ausgabe bytegleich, Jodit-Form mit Blocksatz/`<br>`/`&nbsp;`, gemischte Absätze, unveränderter Bestand ohne „|“, Listen/Tabellen/Linkziele unberührt, Formatierung über `<br>`, Seitenumbruch zwischen zwei Tabellen, Breitenzeile mm/%/gemischt/Komma, zu breit, fehlende und überzählige Werte, verwaiste Breitenzeile, neue Tabelle je Breitenzeile.
- `tests/customer_document_action_text_test.php` bestanden.
- Synthetisches mPDF mit Montserrat 10 pt und 20/20 mm Rändern (produktive Werte, lesend ermittelt) visuell geprüft: Ohne Angabe bricht „Wenzel Logistics GmbH“ wie bisher in der 43-mm-Spalte um, mit `[70mm|50mm]` steht es einzeilig. `[30%|30%|40%]` stimmt, der Seitenumbruch ergibt zwei Seiten. Kein vollständiger Brief mit Briefpapier erzeugt (keine Datenbankverbindung zur Projekt-`.env`).
- Vorbestehend rot und nicht durch diese Änderung verursacht: `tests/customer_document_tool_test.php` (Erwartung `SetDocTemplate(...)` fehlt schon im gesicherten Vorstand), `tests/customer_document_table_tools_test.js` (fehlendes Node-Modul in der lokalen Umgebung, JS-Datei unverändert).
- Offen: produktive Sichtprüfung eines Briefs nach dem Upload, zum Beispiel Vorschau/PDF von Dokument 42 nach Ergänzen von `[70mm|50mm]`. Der Agent schreibt keine produktiven Dokumente.

## Upload und Rückweg

Upload: nur `app/Services/CustomerDocumentService.php`. Manifest: `_manual/kundendokument-pipe-tabelle-upload.json`. Die Datei enthält auch die parallele Grundmandant-GM-3a-Änderung. Diese war vor diesem Paket bereits auf dem Server (Hash gleich), sodass sich gegenüber dem Server nur diese Korrektur unterscheidet.

Sicherung (Serverstand per Hash = lokaler Vorstand): `../WeConnect-Sicherungen/20261126-kundendokument-pipe-tabelle/` mit `SHA256SUMS` und `LIESMICH.md`. Rückweg: gesicherte Datei an denselben Pfad hochladen. Keine Daten betroffen.

## Sicherheit (NIS2-Bezug im betroffenen Umfang)

Die Verarbeitung findet ausschließlich auf dem bereits bereinigten HTML statt (`sanitizeBodyHtml`). Neue Ausgaben sind nur feste Tabellen-Tags mit numerisch erzeugten Breiten. Die Breitenzeile wird per strenger Regex auf Zahlen und `mm`/`%` geprüft. Keine neuen Abfragen, externen Aufrufe, Secrets oder Rechte. Laufzeit: eine Zusatzprüfung je Absatz nur in Brieftexten mit „|“; Texte ohne „|“ werden sofort unverändert zurückgegeben.
