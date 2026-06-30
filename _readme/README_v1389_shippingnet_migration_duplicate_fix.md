# Installation v1389 – Korrektur der Shipping.net-Migration

## Ursache

Die Spalten

- `report_mail_status`
- `report_mail_recipients`
- `report_mail_sent_at`
- `report_mail_error`

waren bereits im `CREATE TABLE shippingnet_company_import_files` enthalten. Die anschließende Ausführung von `ADD COLUMN IF NOT EXISTS` erzeugte in MariaDB/phpMyAdmin Hinweise mit Fehlernummer `#1060`, obwohl keine Migration fehlgeschlagen ist.

## Vorgehen

### Migration 172 wurde bereits ausgeführt

Wenn ausschließlich die genannten `#1060`-Hinweise erschienen sind und keine rote Abbruchmeldung folgte, ist die Datenbankstruktur bereits vollständig. Es muss keine weitere Migration ausgeführt werden.

### Migration 172 wurde noch nicht ausgeführt oder soll auf einem anderen System installiert werden

Die korrigierte Datei verwenden:

```text
_database/migrations/172_shippingnet_company_import_automation.sql
```

Die Datei prüft fehlende Spalten und Indizes nun vor einem `ALTER TABLE` direkt über `information_schema`. Bereits vorhandene Spalten erzeugen dadurch keine Doppelspaltenhinweise mehr.

## Sicherheit

- keine Tabellenlöschung
- keine Spaltenlöschung
- keine Änderung bestehender Importdaten
- wiederholbar auf bereits migrierten Datenbanken
