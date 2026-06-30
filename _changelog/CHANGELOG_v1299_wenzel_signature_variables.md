# v1299 – Wenzel-Signaturvariablen Innendienst/Außendienst

## Neu

- Dynamische Systemvariable `{wenzel.signatur.innendienst}` ergänzt.
- Dynamische Systemvariable `{wenzel.signatur.aussendienst}` ergänzt.
- Beide Variablen werden aus den im Angebot gewählten Wenzel-Ansprechpartnern aufgelöst:
  - `processor` = Innendienst
  - `sales` = Außendienst

## Unterstützte Alias-Schreibweisen

Innendienst:
- `{wenzel.signatur.innendienst}`
- `{wenzel.innendienst.signatur}`
- `{{wenzel_signatur_innendienst}}`
- `{{wenzel_innendienst_signatur}}`
- `{wenzel.signature.processor}`
- `{{wenzel_signature_processor}}`

Außendienst:
- `{wenzel.signatur.aussendienst}`
- `{wenzel.aussendienst.signatur}`
- `{{wenzel_signatur_aussendienst}}`
- `{{wenzel_aussendienst_signatur}}`
- `{wenzel.signature.sales}`
- `{{wenzel_signature_sales}}`

## PDF / Textbausteine

- In PDF-Textbausteinen werden die neuen Variablen als echte Signaturblöcke gerendert.
- SVG-/Bild-Unterschrift und Signaturtext werden analog zur bestehenden Wenzel-Signatur ausgegeben.
- Die neuen Einzelvariablen enthalten keine automatische Grußformel, damit sie flexibel in eigenen Layouts eingesetzt werden können.

## Mail-/Vorlagenkontext

- Angebots-Mailvorlagen können die Variablen ebenfalls auflösen.
- Mehrzeilige Signaturen werden als eigene Absätze behandelt, damit sie nicht in einer Zeile zusammenkleben.

## UI

- Die Variablen werden im Baustein-Editor bei den verfügbaren Variablen angezeigt.
- Die Variablen-Seite zeigt sie als nicht manuell bearbeitbare Systemvariablen.
- Hinweise im Nummernkreis-/Grundwerte-Bereich und bei Baustein-Standardinhalten ergänzt.
