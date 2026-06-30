# v1397 – Kundenliste: Umsätze in einer Spalte

## Änderung

- Die Umsatzdarstellung verwendet wieder genau **eine Tabellenspalte**.
- Im Spaltenkopf stehen zweizeilig:
  - `Umsatz 26` für das aktuelle Jahr
  - `Umsatz` für den Gesamtumsatz
- In den Tabellenzeilen stehen die beiden Beträge in derselben Reihenfolge untereinander.
- Die Bezeichnungen werden in den Detailzeilen nicht wiederholt.
- Die Links zur Jahresauswertung und zur Gesamtauswertung bleiben getrennt erhalten.
- Der Leere-Zustand der Tabelle wurde auf die korrekte Spaltenanzahl angepasst.

## Technik

- Keine Datenbankmigration erforderlich.
- Berechtigungsprüfung, Sammelabfrage und Umsatzcache bleiben unverändert.
