# v1301 PDF Signatur normale Schriftgröße

## Ziel

Die Signaturausgabe im Angebots-PDF soll nicht mehr mit der kleineren Beschreibungsschrift erscheinen, sondern mit der normalen PDF-Grundschriftgröße.

## Änderungen

- Neue zentrale Funktion `offer_pdf_signature_text_font_size()` ergänzt.
- Signatur-Textausgabe verwendet jetzt `offer_pdf_base_font_size()` statt `offer_pdf_small_text_font_size()`.
- Betrifft:
  - `{wenzel.signatur.innendienst}`
  - `{wenzel.signatur.aussendienst}`
  - `{{wenzel_signatur_innendienst}}`
  - `{{wenzel_signatur_aussendienst}}`
  - klassische Wenzel-Signaturblöcke im PDF
- Unterschrift-Grafiken bleiben unverändert über `signature_height_mm` und Offset steuerbar.
- PDF-CSS für Signaturzeilen auf normale Signaturschriftgröße angepasst.

## Ergebnis

Signaturtexte wie Name, Funktion, E-Mail und Telefon werden im PDF mit normaler Angebots-Schriftgröße ausgegeben.
