# v1157 – Frachtkosten PDF: Zeilenumbruch vor Lademittel

## Änderung
- In der PDF-Metazeile der Frachtkostenmatrix wird vor `Lademittel:` ein Umbruch gesetzt.
- `Zonenmodell` bleibt in der ersten Zeile.
- `Lademittel`, `Gewicht` und `Palettenhöhe` stehen gemeinsam in der zweiten Zeile.
- Anpassung gilt für mPDF-HTML-Ausgabe und SimplePdf-Fallback.

## Beispiel
Vorher:
`Zonenmodell: STMK * Feldbach * 4 Zonen * LDM · Lademittel: Lademeter · Gewicht: 0–1.750 kg · Palettenhöhe: 220 cm`

Jetzt:
`Zonenmodell: STMK * Feldbach * 4 Zonen * LDM`
`Lademittel: Lademeter · Gewicht: 0–1.750 kg · Palettenhöhe: 220 cm`
