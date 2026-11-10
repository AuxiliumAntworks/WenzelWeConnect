# Mandantenbezogener Angebots-Papierkorb aktivieren (09.11.2026)

Nutzerauftrag 09.11.2026: Papierkorb für Mandanten aktivieren (Anlass: WEC26-00001 im Papierkorb, `/system/offers/trash?tenant=3` meldete „Mandantenbezogener Papierkorb ist nicht freigegeben.“).

## Ausgangslage (online lesend geprüft, 09.11.2026)

- `TENANT_OFFER_READS=1`, `TENANT_WORKSPACE_UI=1`, Bereich „Angebote“ für WeCombi (Mandant 3) freigegeben; `TENANT_OFFER_TRASH` fehlte. Der Nutzer hat `TENANT_OFFER_TRASH=1` online und lokal eingetragen.
- Das Schema des Mandanten-Papierkorbs (`offers.tenant_trash_revision`, `tenant_offer_trash_audit`) bestand bisher nur als lokales Testskript `tools/local-test/tenant-offer-trash.sql` und fehlte online.
- Berechtigung `offers.trash` (Migration 491) ist online vorhanden.

## Migration 494

`_database/migrations/494_tenant_offer_trash.sql`: Spalte `offers.tenant_trash_revision` (Startwert 0) und Tabelle `tenant_offer_trash_audit` mit Fremdschlüsseln auf `offers(tenant_id,id)` (vorhandener Index `uq_offers_tenant_identity`) und `users(id)`. Additiv, wiederholbar, keine Änderung bestehender Angebote. Sperrzeit: Spaltenergänzung am Tabellenende (MariaDB 10.11, 923 Angebote).

Ablauf: Datei hochladen, `php tools/migrate.php migrate --dry-run` (zeigt nur 494, sofern keine weiteren offen), dann `php tools/migrate.php migrate`.

## Lokal geprüft

- Isolierte MariaDB: zweimalige Ausführung ohne Fehler; Fremdschlüssel weisen falschen Mandanten bzw. unbekannten Benutzer ab.
- `MigrationRunner`: Probelauf zeigt 494, Ausführung, erneuter Lauf führt nichts aus.
- `tests/tenant_offer_trash_mariadb_test.php` mit dem Schema aus Migration 494 statt des Testskripts: bestanden (Objekt-/Bereichs-/Rollenprüfung, Verschieben/Wiederherstellen, veraltete Formulare, Audit-Rollback, Mitgliedschaftsentzug).
- Nicht geprüft: Aufruf im Zielsystem nach der Migration.

## Rückweg

`TENANT_OFFER_TRASH` entfernen sperrt die Papierkorbrouten wieder; Spalte und Tabelle können bleiben (vom übrigen Code nicht verwendet).

## Offen

- Der bisherige Papierkorbweg (`OfferTrashService`, läuft, solange der Arbeitsmandant den Bereich „Angebote“ nicht freigegeben hat, derzeit Wenzel) prüft keinen Mandanten und listet/verändert Angebote aller Mandanten. WEC26-00001 wurde am 09.11.2026 16:53:03 UTC über diesen Weg (Ereignis `offer.hidden`, Benutzer 15) ausgeblendet. Absicherung gesondert abstimmen.
