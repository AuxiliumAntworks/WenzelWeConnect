# v1141 Service-Sparten Migration idempotent

## Behoben

- Migration `130_offer_service_sectors.sql` erzeugt keine Duplicate-Warnings mehr für bereits vorhandene Standard-Sparten.
- `CREATE TABLE IF NOT EXISTS` wurde durch eine `information_schema`-Prüfung mit vorbereitetem Statement ersetzt, damit auch die Tabellen-Existenz nicht als Hinweis/Note ausgegeben wird.
- Standard-Sparten werden nur eingefügt, wenn der jeweilige Code noch nicht vorhanden ist.

## Betroffen

- `database/migrations/130_offer_service_sectors.sql`
