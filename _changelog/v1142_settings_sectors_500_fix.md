# v1142 - Fehler 500 bei Einstellungen / Sparten behoben

## Ursache
Die Sparten-Tabelle `offer_block_sectors` existierte auf der Datenbank bereits mit `code` als Primärschlüssel. Die neue Verwaltungsseite ging aber von einer numerischen `id`-Spalte aus.

## Änderung
- Spartenverwaltung verwendet jetzt `code` als stabilen Schlüssel.
- Bearbeiten, Speichern und Deaktivieren funktionieren ohne `id`-Spalte.
- Schema-Ensure erzeugt keine neue inkompatible Tabellenstruktur.
- Standard-Sparten werden nur eingefügt, wenn der Code fehlt.

## Geändert
- `public/index.php`
- `database/migrations/131_offer_service_sectors_code_pk_compat.sql`
