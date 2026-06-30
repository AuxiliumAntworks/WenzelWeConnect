# v1310 – mPDF Timeout bei Angebots-PDF entschärft

## Problem

Beim Generieren eines Angebots-PDFs konnte mPDF mit folgendem Fehler abbrechen:

```text
Maximum execution time of 30 seconds exceeded in vendor/mpdf/mpdf/src/Mpdf.php
```

Betroffen war insbesondere die Angebots-PDF-Ausgabe nach der Einführung nativer Seitenumbrüche und komplexerer Baustein-/Textinhalte.

## Ursache

mPDF musste das komplette Angebots-HTML inklusive aller Seitenumbrüche als eine große Layoutstruktur berechnen. Bei bestimmten Kombinationen aus Tabellen, Blöcken, Seitenumbrüchen und Editor.js-Inhalten kann das zu sehr teuren Layoutberechnungen führen.

## Umsetzung

- Angebots-HTML wird vor der Ausgabe an mPDF in Seiten-Segmente aufgeteilt.
- `<pagebreak />` wird nicht mehr als Teil der großen HTML-Gesamtstruktur an mPDF übergeben.
- Seitenwechsel werden serverseitig über `$mpdf->AddPage()` ausgeführt.
- CSS wird separat über `HTMLParserMode::HEADER_CSS` geladen.
- HTML-Teilsegmente werden über `HTMLParserMode::HTML_BODY` geschrieben.
- Inhalte mit manueller Seitenumbruchvariable werden so gewrappt, dass der Seitenumbruch nicht innerhalb eines DIV-/P-Blocks liegt.
- mPDF-Performanceoptionen `simpleTables`, `packTableData` und `useSubstitutions=false` ergänzt.
- `set_time_limit(120)` als zusätzlicher Schutz für komplexe Angebote ergänzt.

## Wichtig

Die bestehende PDF-Optik bleibt erhalten. Die Änderung betrifft primär die Übergabe- und Renderingstrategie an mPDF.

## Geändert

- `public/index.php`
