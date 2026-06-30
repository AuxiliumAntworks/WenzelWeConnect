# v388 Benutzerrollen und Berechtigungssystem

## Neu
- Administrationsbereich `/admin/roles` für Rollen und Berechtigungen.
- Rollen können angelegt, bearbeitet und gelöscht werden.
- Systemrollen bleiben geschützt.
- Berechtigungen werden gruppiert angezeigt.
- Benutzerverwaltung bleibt mit Rollen-Zuordnung verknüpft.
- Navigation um „Rollen & Rechte“ ergänzt.

## Datenbank
- Migration `094_roles_permissions_system.sql` ergänzt Standardrechte und Standardrollen:
  - Administrator
  - Innendienst
  - Außendienst
  - Lesender Zugriff

## Technisch
- Superadmin behält Vollzugriff.
- Neue Berechtigungen werden per `INSERT IGNORE` ergänzt, bestehende Daten bleiben erhalten.
- Audit-Logs für Speichern/Löschen von Rollen.
