# v1369 – Umsatzimport Import-ID und Audit-Layer

- Kritischen Fehler bei der Ermittlung der neuen Importlauf-ID behoben.
- `lastInsertId()` wird nach auditierten INSERTs nicht mehr verwendet.
- Importlauf wird eindeutig über die SHA-256-Prüfsumme ermittelt.
- Hängende `processing`-Läufe können beim Cronlauf kontrolliert neu gestartet werden.
- Technische Umsatzbuchungen, Importläufe und Importfehler werden vom globalen Feld-Audit ausgenommen.
- Vollständige Nachvollziehbarkeit bleibt über Importlauf, Quelldatei, Rohdaten und Fehlerprotokoll erhalten.
- Keine Datenbankmigration erforderlich.
