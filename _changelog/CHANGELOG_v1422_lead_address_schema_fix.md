# v1422 – Lead-Adressabfrage schemakompatibel

- Fehler `Unknown column is_active in WHERE` auf der Lead-Detailseite behoben.
- Die optionale Spalte `customer_addresses.is_active` wird vor Verwendung über das Datenbankschema geprüft.
- Installationen ohne diese Spalte laden Haupt-, Projekt-, Niederlassungs- und weitere Kundenadressen ohne Aktivfilter.
- Der bisherige wirkungslose Fallback wurde entfernt; der Fehler konnte bereits beim `prepare()` auftreten.
- Keine Datenbankmigration erforderlich.
