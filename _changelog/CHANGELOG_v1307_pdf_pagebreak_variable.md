# v1307 – PDF-Seitenumbruch per Variable

## Neu

- Systemvariable `{{pdf_pagebreak}}` ergänzt.
- Die Variable erzeugt im Angebots-PDF einen manuellen Seitenumbruch.
- Die Variable wird im PDF nicht als sichtbarer Text angedruckt.
- Plaintext-/Fallback-Ausgaben entfernen die Seitenumbruchvariable sauber.

## Unterstützte Schreibweisen

- `{{pdf_pagebreak}}` – empfohlene Schreibweise
- `{{pdf.pagebreak}}`
- `{{pagebreak}}`
- `{{page_break}}`
- `{{seitenumbruch}}`
- `{pdf.pagebreak}`
- `{pagebreak}`
- `{seitenumbruch}`

## UI

- Variable in der Variablenliste im Baustein-Editor ergänzt.
- Variable unter Einstellungen → Variablen als Systemvariable ergänzt.
- Hilfetexte bei Standardinhalten/Mustertexten ergänzt.

## Technisch

- Umsetzung über PDF-spezifisches Token `__WENZEL_PDF_PAGEBREAK__`.
- Seitenumbruch wird nach Editor.js-Rendering in `<div class="pagebreak"></div>` umgewandelt.
- Funktioniert als eigener Absatz und als eigene Zeile innerhalb eines Editor.js-Absatzes.
