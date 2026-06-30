# v1138 – Frachtkosten SPOT: Gewicht und Palettenhöhe

## Geändert
- Frachtkosten-SPOT-Zeilen enthalten jetzt eigene Felder für Gewicht in kg und Palettenhöhe in cm.
- Speicherung über `spot_weight_kg[]` und `spot_pallet_height_cm[]` ergänzt.
- Normalisierung bestehender Spot-Zeilen ist rückwärtskompatibel.
- PDF-/HTML-Ausgabe zeigt Gewicht und Höhe je Spot-Zeile als eigene Spalte „Gewicht / Höhe“.
- Text-/Plain-Ausgabe enthält Gewicht und Höhe ebenfalls.
- JavaScript für „Zeile hinzufügen“ erweitert.

## Technische Prüfung
- `php -l public/index.php` erfolgreich.
