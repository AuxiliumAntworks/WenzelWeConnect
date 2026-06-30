# v398 Audit echte Feldänderungen

## Korrigiert
- Änderungsprotokoll zählt bei Formularspeicherungen nur noch tatsächlich geänderte Felder.
- Nicht gesendete DB-Spalten werden nicht mehr fälschlich als Änderung gegen `NULL` bewertet.
- Editor.js-/JSON-Metadaten werden beim Vergleich normalisiert.
- Feld `internal_note` wird im Log als **Interne Notiz** angezeigt.
- Vorher/Nachher-Ausgabe unterstützt jetzt auch die Schlüssel `before` / `after` aus der zentralen Audit-Diff-Logik.

## Hintergrund
Bei der Angebotsbearbeitung wurden bisher teilweise alle Datenbankfelder mit einem Teil-POST verglichen. Dadurch entstanden künstliche Änderungen, obwohl nur ein einzelnes Feld bearbeitet wurde.
