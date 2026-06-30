# v389 Rollen-/Rechte-Migration Duplicate-Key-Fix

## Problem
Beim erneuten Ausführen der Rollen-/Rechte-Migration wurden Duplicate-Key-Warnungen für `role_permissions` erzeugt, z. B. `Doppelter Eintrag 1-1 für Schlüssel PRIMARY`.

## Korrektur
- Migration `094_roles_permissions_system.sql` idempotent gehärtet.
- Zuordnungen in `role_permissions` werden nun per `REPLACE INTO ... SELECT` gesetzt.
- Wiederholtes Ausführen erzeugt keine Duplicate-Key-Warnungen mehr.

## Hinweis
Die Warnungen waren kein fachlicher Datenverlust, sondern doppelte Zuordnungen derselben Rolle zu denselben Rechten.
