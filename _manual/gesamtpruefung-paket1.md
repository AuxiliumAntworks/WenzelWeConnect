# Gesamtprüfung 23.11.2026 – Paket 1: Fach-ID nach Insert, Transportauftrags-Dokumente

**Status:** bereitgestellt im Projektordner, lokal geprüft. Nicht hochgeladen, Migration 536 nicht ausgeführt, nicht produktiv geprüft.
**Mandantenumfang:** alle Mandanten (gemeinsamer Code, Nutzerentscheidung 23.11.2026). Datenreparatur betrifft die vorhandenen Transportauftragsteile.

## Befund (live geprüft 23.11.2026)
- `AuditedPDO` schreibt nach jeder auditierten Anweisung auf derselben Verbindung in `change_logs`. Ein einfaches `lastInsertId()` lieferte danach die `change_logs`-ID.
- Kunden-Transportaufträge (`TransportOrderSubmission::store`): 21 von 21 Teilen verweisen mit `order_document_id`/`delivery_document_id` auf `change_logs`-IDs statt auf `lead_documents`. Die richtigen IDs sind nur noch über `change_logs.record_id` ermittelbar (Bereinigung nach 30 Tagen, ältester benötigter Eintrag 22.10.2026). Alle 21 Zuordnungen fachlich geprüft: gleicher Lead, gleiche Teilauftragsnummer, CMR-Auftrag bzw. Lieferschein.
- Rund 60 weitere Stellen verwenden `lastInsertId()` direkt (u. a. Rollen, Mandanten-Angebotsversand, Bereichsrollen, Preislisten, Ausschreibungsanhänge); sie sind durch die zentrale Korrektur mit behoben.

## Änderung
- `AuditedPDO::lastInsertId()` liefert nach einer auditierten Anweisung den Wert, den eine Verbindung ohne Audit liefern würde (Fach-ID), solange die Verbindung seither keine andere Insert-ID erzeugt hat. Nicht auditierte INSERT/REPLACE verwerfen den Merker. `lastInsertIdForTable()` bleibt unverändert.
- Migration 536 setzt die verwaisten Dokumentverweise auf das Dokument, das der `change_logs`-Eintrag ausweist (Schutz: gleicher Lead, Dateiart `-order.pdf`/`-delivery.pdf`, nur verwaiste Verweise, wiederholbar). Live-Probe: trifft 21/21 bzw. 21/21.

## Prüfungen (lokal)
- `tests/audited_pdo_raw_last_insert_id_mariadb_test.php` (neu): 22 Schritte identisch zu PDO ohne Audit (prepared/exec/query, UPDATE/DELETE, INSERT IGNORE, ON DUPLICATE KEY, ausgenommene Tabelle, withoutAudit, Transaktion/Rollback, REPLACE). Alter Stand: scheitert im ersten Schritt (100 erwartet, 900000 geliefert).
- `tests/transport_order_document_ids_repair_mariadb_test.php` (neu): Regelfall repariert, 4 Schutzfälle unverändert, zweiter Lauf ohne Wirkung.
- `tests/audited_pdo_last_insert_id_test.php`: an neue Struktur angepasst; die Ausschreibungsprüfung suchte noch im `TenderController` (war im Ausgangsstand rot) und prüft jetzt alle Quellen unter `app/`.
- Regressionsvergleich alter/neuer Stand über 106 Tests mit Audit-/Insert-ID-/Schemabezug: keine neue rote Prüfung; 28 im Ausgangsstand rote Tests unverändert rot (u. a. `monolith_growth_guard_test.php`).
- `database_schema_request_cache_test.php`: grün.
- Nicht durchgeführt: `tools/migrate.php migrate --dry-run` (Produktivregister unvollständig, Migration wird einzeln ausgeführt).

## Upload und Ausführung
1. `app/Core/AuditedPDO.php` und `app/Core/AuditedPDOStatement.php` **gemeinsam** hochladen.
2. Danach den Inhalt von `_database/migrations/536_transport_order_document_ids_repair.sql` einzeln ausführen – zeitnah wegen der 30-Tage-Bereinigung von `change_logs`.
3. Nachprüfung per prod-read: keine Teile mit Verweis auf ein Dokument außerhalb des Anfrage-Leads.

Hinweis: `tools/backfill-transport-order-dates.php` findet nach der Reparatur erstmals die Dokumente; das Werkzeug wird nicht automatisch ausgeführt.

## Sicherung
`../WeConnect-Sicherungen/20261123-gesamtpruefung-paket1/` (Vorstand der drei geänderten Dateien, Alt-/Zielwerte der 21 Teile, SHA256SUMS, README mit Rückweg).

## Offen (nicht Teil dieses Pakets)
- 129 Zeilen der UID-Prüfung verweisen auf Lauf 173935 (abgebrochener Teildurchgang vom 26.06.2026; Lauf 1 hat seine vollständigen 173 Zeilen). Bereinigung braucht Entscheidung.
- Migrationsnummern: 534 ist durch Adresspool Paket 4a belegt; die Frachtmatrix-Arbeit plant ebenfalls 534/535. Dieses Paket verwendet daher 536.
