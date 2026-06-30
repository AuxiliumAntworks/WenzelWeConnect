# v429 Laufzeiten ohne Icons

## Änderung
- Der PDF-Bereich für Laufzeiten/Staffeldaten wurde von einer engen Tabellenstruktur auf kompakte Informationskarten umgestellt.
- Die Darstellung erfolgt bewusst ohne Icons.
- Jede Staffelzeile wird als ruhige Textkarte mit linker Akzentlinie in #82BC21 ausgegeben.
- Die ursprünglichen Inhalte `Staffel`, `Laufzeit`, `Aufpreis/Hinweis` und `Hinweis` bleiben vollständig erhalten.

## Betroffene Datei
- `public/index.php`

## Technischer Hinweis
Die Funktion `offer_service_scale_rows_pdf_html()` erzeugt nun keine Tabelle mehr, sondern mPDF-stabile Blockelemente mit kontrollierten Schriftgrößen, Abständen und Seitenumbruchverhalten.
