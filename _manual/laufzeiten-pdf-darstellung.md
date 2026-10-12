# Laufzeiten: klare Hierarchie im Angebots-PDF

Stand 08.10.2026: lokal geprüft und zum Nutzerupload bereitgestellt. Upload und produktive Abnahme offen.

## Darstellung und Umfang

Die gewählte Laufzeit erhält einen größeren Titel und einen schmalen Akzent in der bestehenden PDF-Markenfarbe. Die Laufzeitangabe steht direkt darunter; die Beschreibung bleibt vollständig sichtbar. Anmeldung, Abholung und weitere Hinweise stehen im bestehenden Dreispaltenraster mit kleineren Zwischenüberschriften, gleichmäßigen Abständen und einer neutralen oberen Trennlinie. Zentrale PDF-Styles sowie gemeinsame Label/Wert- und Staffel-View verwendet. Keine neuen Farben, Icons oder Änderungen an gespeicherten Bezeichnungen; auch bestehende Formulierungen werden unverändert ausgegeben.

Die explizite Darstellungsoption gilt ausschließlich für den gewählten Laufzeitbaustein. Zusatzleistungen und deren weitere Laufzeiten behalten ihr bisheriges Layout. Beide HTML-PDF-Pfade nutzen dieselbe Darstellung. Lange Detailreihen dürfen umbrechen; der Laufzeitkopf bleibt zusammen. Der native SimplePdf-Fallback bleibt in seinem bisherigen Textlayout inhaltlich erhalten.

Webformulare, Rücksprungaktionen, Berechtigungen, Auswahl, Speicherung und Versand sind nicht betroffen. Daher kein geänderter Desktop-/Mobil-Seitenkopf und keine neue Browser-Assetversion. Keine Migration, keine Aktivierung und kein Datenbankeingriff. Bereits archivierte PDFs bleiben unverändert; die Änderung wirkt bei neuer PDF-Erzeugung.

## Prüfung

- Aktuelles Angebot 658 im vorhandenen PDF-Tab lesend visuell aufgenommen; Ausgangsdarstellung entspricht dem Nutzerbild. Alle sechs betroffenen Serverdateien vor Bereitstellung ausschließlich lesend verglichen und identisch zum lokalen Ausgangsstand bestätigt.
- Isolierte Arbeitskopie mit eigenen App-/Composer-Dateien und synthetischen SQLite-Daten. Kein Produktions-POST, Statuswechsel, Versand oder Upload.
- Vorher/Nachher: unveränderte Textinhalte; Zusatzleistungs-HTML bytegleich. PHP-Syntax der sechs Laufzeitdateien und des neuen Regressionstests bestanden.
- Neue Regression `tests/offer_transit_pdf_layout_test.php`: beide PDF-Pfade, sämtliche Angaben, Escaping, leere/minimale/lange Inhalte und Klartext-Fallback. Bestehende Service-Renderer-, Laufzeit-, Gruppen-, Seitenumbruch-, Mindestbetrag-, Mandanten-PDF-/Staffel- und Typografieprüfungen bestanden.
- Sechs gerenderte mPDF-Testseiten mit Standardfall, Mandantenpfad, 40 langen Detailblöcken über mehrere Seiten, wenigen Angaben und Position nahe dem Seitenende visuell geprüft. Vorher-Probe und native PDF-Probe ebenfalls gerendert und angesehen. A4-Probe zusätzlich auf 390 Pixel Breite betrachtet; festes PDF-Seitenformat, keine responsive Webansicht.
- Grafik-Richtliniencheck ausgeführt: bestehende projektweite Risikosignale außerhalb der geänderten Dateien. Bestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert; PDF-Erzeugung erfolgreich.
- Grenzen: keine vollständige operative PDF neu erzeugt; produktive PDF-Musterseite nicht geprüft. Nach Nutzerupload müssen tatsächliche Zielausgabe und Seitenumbrüche im vollständigen Angebot bestätigt werden.

## Upload und Rückweg

Die sechs PHP-Dateien aus `laufzeiten-pdf-darstellung-upload.json` zusammen übertragen: Styles und Staffel-View, Renderer/Adapter, abschließend die gemeinsame Service-PDF-View. Vorher Serverdateien sichern. Keine Migration und keine neue Einstellung. Für den Rückweg nur diese Dateien aus der Sicherung wiederherstellen; keine Datenbankrücksicherung.

Offener Punkt: Nutzerupload und anschließende Zielsystemprüfung einer regulär neu erzeugten Angebots-PDF. Abschlusskriterium: größerer Laufzeittitel mit Markenakzent, getrennte Detailblöcke, unveränderte Inhalte und keine abgeschnittenen Angaben im vollständigen Angebot. Kein produktives Angebot ausschließlich zur Prüfung speichern oder versenden.
