# v1139 – Frachtkosten SPOT: Gewicht/Höhe unter Lademittel

## Änderung
- Im Bearbeitungsformular des Bausteins **Frachtkosten SPOT** wurden die Felder **Gewicht kg** und **Palettenhöhe cm** aus eigenen Tabellenspalten entfernt.
- Beide Felder stehen jetzt direkt unter dem Feld **Lademittel / Größe** in der zweiten Zeile.
- Die PDF-/HTML-Ausgabe führt Gewicht und Höhe ebenfalls direkt unter dem Lademittel an.

## Ziel
- Kompaktere Darstellung der Spot-Matrix.
- Kein zusätzlicher Spaltenverbrauch für Gewicht und Höhe.
- Klarere fachliche Zuordnung: Gewicht/Höhe gehören zum jeweiligen Lademittel.

## Geändert
- `public/index.php`
