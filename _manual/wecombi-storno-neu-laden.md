# WeCombi: Stornogebühren Intermodal aus dem Baustein neu laden (Migration 542)

Nutzerauftrag 25.11.2026: „Bei allen Offerten WeCombi die Intermodal-Stornobedingungen aus dem Baustein neu laden.“

## Entscheidungen (Nutzerantworten 25.11.2026)

- Mandant: nur WeCombi.
- Umfang: alle 21 WeCombi-Angebote, auch das freigegebene WEC26-00006 und die Angebote im Papierkorb (WEC26-00012, WEC26-00021).
- Jede Instanz bekommt die vollständige aktuelle Vorbelegung. Das gilt auch für Instanzen, die bisher nur „Allgemeine Buchungen“ oder nur „Fixplätze“ enthielten. WEC26-00006 und WEC26-00021 haben je zwei Instanzen. Bei WEC26-00021 sind beide aktiv, der Text erscheint im PDF dann doppelt. Bei WEC26-00006 ist eine der beiden ausgeschaltet.
- Ausgeschaltete Instanzen werden ebenfalls neu geladen.

## Ist-Stand vor der Änderung (Produktion, lesend 25.11.2026)

- Baustein 66 `intermodal.cancellation_fees`, Vorbelegung zuletzt am 25.11.2026 um 10:25:03 geändert. „Allgemeine Buchungen“: „Stornierung am Vortag bis 12:00 Uhr | es entstehen keine Kosten“, ohne Gebührenzeilen.
- 26 Instanzen in 21 WeCombi-Angeboten, keine davon entspricht der Vorbelegung. 13 enthalten nur den alten Abschnitt „Allgemeine Buchungen“, 12 enthalten beide Abschnitte im alten Stand und 1 nur „Fixplätze“.
- Seitenumbruch, Struktur, Sortierung und Ausrichtung entsprechen bei allen Instanzen bereits der Vorbelegung.
- `updated_at` 10:25:03 bei den Instanzen stammt vom Speichern des Bausteins (Bearbeitungsstatus), nicht von einer Inhaltsänderung.

## Wirkung

Migration 542 übernimmt bei diesen Instanzen den Titel und den Inhalt aus der Vorbelegung. In `data_json` setzt sie `loaded_from_block`, `template_reloaded_at` und `template_reloaded_source = migration_542`, wie beim Neu-Laden in der Bausteinbearbeitung (ohne Benutzer). Nicht verändert werden Angebotsstatus, Freigaben, Bearbeitungsstatus, Ein-/Ausschaltung, andere Bausteine, andere Mandanten, versendete PDFs und Archive. Ein Audit-Eintrag je Instanz entsteht nicht (Migration). Nachweis sind diese Notiz und die Sicherung.

Das freigegebene WEC26-00006 weicht danach inhaltlich vom Stand bei der Freigabe ab (ausdrückliche Nutzerentscheidung). Für dieses Angebot sind keine Freigabedokumente (`tenant_offer_approval_documents`) vorhanden.

## Ausführung

Migration `542_wecombi_intermodal_cancellation_reload.sql` einzeln ausführen (nicht `tools/migrate.php migrate`). Danach lesend prüfen:
`SELECT COUNT(*), SUM(i.content=b.default_content) FROM offer_block_instances i JOIN offer_blocks b ON b.id=i.block_id AND b.code='intermodal.cancellation_fees' JOIN offers o ON o.id=i.offer_id JOIN app_tenants t ON t.id=o.tenant_id AND t.code='wecombi'` → erwartet 26/26. Anschließend ein PDF sichten.

## Sicherung und Rückweg

`../WeConnect-Sicherungen/20261125-wecombi-storno-neu-laden/` (siehe LIESMICH.md). Die Rücksicherung erfolgt als neue Migration aus `ruecksicherung_offer_block_instances.sql`.

## Prüfungen

- `tests/wecombi_storno_reload_migration_mariadb_test.php` grün auf isolierter MariaDB 10.11 mit Produktivstruktur (`tests/support/wecombi_storno_reload_ddl.sql`), zwei Läufe.
- Simulation mit den 26 gesicherten Echtdatensätzen: 26/26 entsprechen danach der Vorbelegung.
- Offen: PDF-Sichtprüfung nach Ausführung (lokal nicht gerendert).
