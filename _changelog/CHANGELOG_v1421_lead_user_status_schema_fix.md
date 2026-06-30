# v1421 – Lead-Benutzerstatus Schema-Fix

- Fehler beim Laden der Lead-Detailseite behoben.
- Die Folgetermin-Funktion filtert Benutzer jetzt korrekt über `users.status = "active"` statt über die nicht vorhandene Spalte `users.is_active`.
- Keine Datenbankmigration erforderlich.
