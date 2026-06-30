# v365 – Kundenportal: Logogröße und deutsche Status-Badges

## Geändert
- In den Kundenportal-Einstellungen kann die Logo-Höhe zentral gepflegt werden.
- Die öffentliche Portalseite verwendet die konfigurierte Logo-Höhe responsiv.
- Portal-Stati werden auf Deutsch ausgegeben, z. B. `accepted` → `Angenommen`.
- Status-Badges verwenden das globale Ampelsystem:
  - Angenommen = Grün
  - Änderung angefordert / Prüfung = Gelb
  - Abgelehnt / kritisch = Rot

## Migration
- `database/migrations/089_customer_portal_logo_status_display.sql`
