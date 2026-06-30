# v1436 – PDF-Textausgabe: Zeilenumbrüche und Absätze erhalten

## Korrektur

- Editor.js-`<br>`-Umbrüche werden vor dem Entfernen von HTML in echte Zeilenumbrüche umgewandelt.
- Gilt zentral für die Plaintext-Konvertierung von Editor.js-Inhalten.
- Zertifizierungen im PDF-Unternehmenskontakt werden wieder sauber zeilenweise ausgegeben.
- Bestehende Zertifizierungen und rechtliche Angaben, die versehentlich als Editor.js-JSON gespeichert wurden, werden lesbar angezeigt und beim nächsten Speichern in mehrzeiligen Klartext normalisiert.
- Die Felder „Zertifizierungen“ und „Weitere rechtliche Angaben“ sind ausdrücklich von der globalen Editor.js-Initialisierung ausgenommen.
- Absatzabstände werden erhalten; mehr als zwei aufeinanderfolgende Leerzeilen werden normalisiert.

## Beispiel

Vorher:

`ISO 9001:2015AEOBewilligungGLA Golden Membership`

Nachher:

```text
ISO 9001:2015
AEOBewilligung
GLA Golden Membership
```

## Technik

- Keine Datenbankmigration erforderlich.
- Keine Änderung an mPDF oder Vendor-Dateien.
- Build-ID: `v1436_pdf_multiline_text_fix`
