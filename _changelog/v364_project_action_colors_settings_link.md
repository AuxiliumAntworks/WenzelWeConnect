# v364 – Globale Aktionsfarben und Kundenportal-Link

## Geändert
- Die Ampelfarben sind nicht mehr nur Kundenportal-Einstellungen, sondern globale Projekt-Aktionsfarben.
- Neuer Einstellungsbereich: `/admin/settings/project-colors`.
- Link zu **Aktionsfarben** in der Einstellungsübersicht und in der Admin-Navigation ergänzt.
- Link zu **Kundenportal** in der Admin-Navigation ergänzt.
- Kundenportal verwendet die neuen globalen Farbschlüssel.
- Alte Kundenportal-Farbschlüssel bleiben als Fallback lesbar.

## Datenbank
Neue Migration:
- `database/migrations/088_project_action_colors.sql`
