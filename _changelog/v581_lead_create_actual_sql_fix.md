# v581 – Lead-Anlage: tatsächlicher SQL-Fix

## Fehlerursache
`db_table_columns()` liefert ein assoziatives Spalten-Set (`Spaltenname => true`).
Die Lead-Anlage in v580 prüfte dieses Set fälschlich mit `in_array()`. Dadurch wurden vorhandene
Spalten als nicht vorhanden behandelt und Fallback-SQLs erzeugt.

## Korrekturen
- Spaltenprüfungen auf `isset($cols['spalte'])` umgestellt.
- SQL-Bezeichner sauber mit Backticks escaped.
- Leere String-Fallbacks durch portable NULL-Ausdrücke ersetzt.
- Kunden-, Angebots-, Benutzer- und Ansprechpartnerabfragen einzeln abgesichert.
- Fehler werden protokolliert und im Adminformular angezeigt, statt HTTP 500 auszulösen.
