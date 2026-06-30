# v1169 – Frachtkosten SPOT: Einzelpreis und Gesamtpreis wiederhergestellt

## Behoben
- In Frachtkosten SPOT waren Einzelpreis-Ausgabe und Gesamtpreisberechnung nicht mehr sichtbar.

## Geändert
- SPOT-Matrix zeigt wieder getrennte Spalten für Einzelpreis und Gesamtpreis.
- Gesamtpreis wird im Bearbeitungsformular live berechnet: Anzahl × Einzelpreis.
- PDF-/HTML-Ausgabe zeigt Einzelpreis und Gesamtpreis je Zeile.
- Plain-/Fallback-Ausgabe enthält Einzelpreis und Gesamtpreis.
- Bestehendes Feld `spot_price[]` bleibt als Einzelpreis erhalten; keine Datenbankänderung notwendig.

## Nicht geändert
- Speicherung der SPOT-Zeilen bleibt kompatibel.
- Gewicht und Palettenhöhe bleiben unter dem Lademittel in der zweiten Zeile.
