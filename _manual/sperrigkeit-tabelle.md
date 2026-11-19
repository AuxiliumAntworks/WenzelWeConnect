# Sperrigkeit als Tabelle im PDF (12.11.2026)

## Auftrag und Entscheidungen

Nutzerauftrag 12.11.2026 „Tabellenformatierung ermöglichen“ für den Baustein Sperrigkeit (Freitextzeilen unter der Angebotsmatrix). Entscheidungen des Nutzers:

- Die Eingabe bleibt ein Freitextfeld je Zeile. Ein „|“ im Text trennt im PDF Spalten; das Zeichen selbst wird nicht gedruckt.
- Die letzte Spalte ist rechtsbündig (`pdf.table.numeric`).
- Gilt für alle Mandanten und alle PDF-Vorlagen (gemeinsamer Renderer).
- Nachtrag 12.11.2026: „||“ trennt ebenfalls Spalten und füllt den Zwischenraum an genau dieser Stelle mit Punkten; der Block bleibt kompakt. Kürzere Zeilen werden von links aufgefüllt. Im Formular steht ein Hilfetext.

## Verhalten

- Enthält keine Zeile ein „|“, ist die Ausgabe byte-gleich zum bisherigen Stand (mPDF und SimplePdf gegen den alten Renderer verglichen).
- Sobald eine Zeile ein „|“ enthält, wird der ganze Sperrigkeitsbereich als Tabelle ausgegeben:
  - Spalten erhalten ihre natürliche Breite direkt neben „Sperrigkeit:“. Bei Überlänge werden nur die breitesten Spalten verkleinert und umbrochen.
  - Zeilen werden von links aufgefüllt; hat eine Zeile weniger Zellen als die breiteste Zeile, bleiben ihre hinteren Spalten leer. Rechtsbündig ist die letzte Spalte der Tabelle.
  - „||“ füllt den Zwischenraum nach der Zelle mit Punkten: bis zum Anfang der nächsten Spalte bzw. bis zum rechtsbündigen Wert der letzten Spalte. Bricht die Zelle um, stehen Punkte und Folgewert in ihrer letzten Zeile. mPDF nutzt `<dottab>`, SimplePdf berechnet die Punkte über Helvetica-Metriken.
  - Ein führendes oder abschließendes „|“ (z. B. `| IBC | 1.000 kg |`) erzeugt keine leere Spalte.
  - Zeilen ohne „|“ und historische Zahlenzeilen („1.750 kg je ldm“) laufen über die volle Breite.
- Gespeicherte Daten und Speichern bleiben unverändert. Formular: Hilfetext `wc-field__help` unter den Zeilen (über `aria-describedby` mit jedem Feld verknüpft), sonst unverändert. Bereits archivierte PDFs werden nicht neu erzeugt.

## Dateien

- `app/Views/offers/freight/bulkiness.php`, `bulkiness-row.php`: Hilfetext (Nachtrag).

- `app/Views/OfferFreightBulkinessRenderer.php`: Tabellenaufbereitung für den HTML-/mPDF-Weg und den SimplePdf-Weg.
- `app/Pdf/SimplePdf.php`: additive Methoden `labelValueTable()` und `textWidth()` (Helvetica-Metriken) für die rechtsbündige Spalte im nativen Weg.
- Test: `tests/offer_freight_bulkiness_table_pdf_test.php`.

## Prüfungen (lokal)

- Neuer Test: Spaltentrennung, linke Kante der ersten Spalte, rechte Kante der letzten Spalte, Dreispaltenzeile, Escaping, lange Zellen, Rand, Folgetext. Jeweils mit mPDF `simpleTables=true` (DejaVu Sans, Helvetica) und SimplePdf.
- Visuell geprüft: mPDF DejaVu Sans, Montserrat (Mandantenschrift) und SimplePdf.
- Bestandstests grün: `freight_bulkiness_freetext_pdf_test`, `freight_bulkiness_units_pdf_test`, `offer_freight_bulkiness_pdf_test`, `offer_freight_bulkiness_test`, `offer_freight_bulkiness_clone_test`, `offer_freight_bulkiness_layout_test`, `tenant_offer_pdf_bulkiness_test`.
- `monolith_growth_guard_test` ist rot, wegen paralleler, nicht zu diesem Paket gehörender Änderungen an `OfferStatusService`/`OfferEditLockService`.

## Stand

- Paket 1 (Spalten mit „|“): laut Hashabgleich vom Nutzer hochgeladen (12.11.2026, 12:25–12:28 UTC), produktive Abnahme offen.
- Nachtrag (Füllpunkte, Auffüllen von links, Hilfetext): lokal geprüft und bereitgestellt, nicht hochgeladen. Manifest `sperrigkeit-fuellpunkte-upload.json`, Sicherung `../WeConnect-Sicherungen/20261112-sperrigkeit-fuellpunkte/`.
- Nachtrag geprüft: Regressionstest (mPDF simpleTables DejaVu/Helvetica und SimplePdf), Sichtprüfung inkl. Montserrat, Vergleich ohne „|“ byte-gleich, Formular mit Playwright bei 1440/800/390/320 px (befüllt, langer Text, Fehler, neue Zeile). `offer_freight_bulkiness_browser_test.js` und `offer_freight_bulkiness_compact_browser_test.js` sind schon vorher rot: Sie erwarten die frühere Einheiten-Auswahl.

## Offen

- Nach dem Upload ein Angebots-PDF mit „|“- und „||“-Zeilen im Zielsystem prüfen.

## Rückweg

Sicherung: `../WeConnect-Sicherungen/20261112-sperrigkeit-tabelle/` (SHA-256-Liste, Herkunft hashgleich mit dem Server). Beide Dateien zurückspielen; keine Daten betroffen.
