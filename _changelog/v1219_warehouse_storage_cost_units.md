# v1219 · Lagerlogistik Lagerkosten-Einheiten

## Änderung

Im Lagerlogistik-Baustein wurden die Einheiten des Moduls **Lagerkosten** angepasst.

Neue Auswahl:

- je Tag je Lademittel
- je Woche je Lademittel
- je Monat je Lademittel
- je Jahr je Lademittel
- pauschal

## Kompatibilität

Bestehende gespeicherte Einheiten werden beim Laden normalisiert:

- `per_day` → `je Tag je Lademittel`
- `per_week` → `je Woche je Lademittel`
- `per_month` → `je Monat je Lademittel`
- `per_year` → `je Jahr je Lademittel`
- alte reine `je Lademittel`-Werte → `je Tag je Lademittel`

## Technik

Keine Datenbankänderung. Die Anpassung betrifft ausschließlich die Moduldefinitionen und die Normalisierung/Ausgabe im bestehenden Lagerlogistik-Datenmodell.
