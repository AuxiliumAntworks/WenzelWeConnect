# v405 – PDF Frachtkosten: PLZ-Zeilenbreite begrenzt

## Geändert
- Die PLZ-Ausgabe in Frachtkosten-Matrixen wird für PDF-Ausgaben gezielt umbrochen.
- PLZ-Bereiche werden in der PLZ-Zeile auf kompakte Zeilen mit maximal ca. 15 Zeichen verteilt.
- Beispielausgabe:
  - `10-15, 20-22,`
  - `30-37, 40,`
  - `43-46, 48-51,`
  - `53-57, 88-89,`
  - `95-98`

## Technisch
- Neue Helferfunktionen für PLZ-Ausgabe im PDF-Kontext:
  - `offer_plz_label_pdf_lines()`
  - `offer_plz_label_pdf_text()`
  - `offer_plz_label_pdf_html()`
- HTML-/mPDF-Ausgabe nutzt `<br>` für kontrollierte Umbrüche.
- SimplePdf-Fallback respektiert explizite Zeilenumbrüche in Tabellenzellen.

## Ziel
- Keine überbreiten PLZ-Zellen mehr in der PDF-Frachtkostenmatrix.
- Bessere Lesbarkeit bei vielen PLZ-Bereichen pro Zone.
