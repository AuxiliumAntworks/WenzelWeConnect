# v390 Permissions Duplicate-Key-Fix

- Stammdaten-Inserts für `permissions` von `INSERT IGNORE` auf `ON DUPLICATE KEY UPDATE` umgestellt.
- Standardrollen-Inserts ebenfalls idempotent aktualisiert.
- Wiederholtes Ausführen der Migration erzeugt keine Duplicate-Key-Warnungen für `permissions.code` mehr.
