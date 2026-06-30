# v1152 Frachtkosten PDF: Gewicht und Palettenhöhe anzeigen

## Behoben

- Gewicht und Palettenhöhe wurden in der Frachtkosten-Bearbeitung gespeichert/geführt, aber im PDF nicht zuverlässig angezeigt.
- Die PDF-Datenabfrage für Angebotsfrachtkosten lädt jetzt `freight_tariff_sets.pallet_height_cm` mit.
- Die PDF-Metazeile nutzt zuerst die Angebots-Grunddaten; falls diese bei älteren/übernommenen Matrizen fehlen, werden Gewicht und Palettenhöhe aus den aufgelösten Matrix-/Tarifdaten angezeigt.
- Auch der native PDF-Fallback zeigt Gewicht und Palettenhöhe in der Metazeile an.

## Wichtig

- Es werden keine Stammdaten aus dem PDF-Rendering ins Angebot zurückgeschrieben.
- Der Fallback dient ausschließlich der Anzeige im PDF.
