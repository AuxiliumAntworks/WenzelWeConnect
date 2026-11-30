-- 567_translogica_import_tenant_provenance.sql
-- Nutzerentscheidung GM-5 (28.11.2026): Fehler beheben und falsch zugeordnete Altdaten per Migration korrigieren.
-- Zweck: Translogica-Importläufe weiterer Mandanten (live GlobalMind-Läufe 4, 5, 13 und WeCombi-Läufe 6, 7, 16) haben
--   Stammdatenprotokoll (customer_master_audit.tenant_id) und „angelegt von Mandant“ neuer Ansprechpartner
--   (customer_contacts.created_tenant_id) unter dem Bestandsmandanten geschrieben, weil der Import ohne Arbeitsmandant läuft.
--   Der Code schreibt ab diesem Paket den Mandanten des Laufs; diese Migration ordnet die Altzeilen dem Laufmandanten zu.
-- Zuordnung exakt über translogica_import_log (Lauf, Mandant, Tabelle, Datensatz-ID); beim Protokoll zusätzlich über den
--   auslösenden Benutzer und das Zeitfenster des Laufs. Geändert werden nur Zeilen, die noch den Bestandsmandanten tragen.
-- Auswirkung auf Bestandsdaten: live 28.11.2026 575 Ansprechpartner (545 GlobalMind, 30 WeCombi) und 732 Protokollzeilen
--   (702 GlobalMind, 30 WeCombi); vorher gesichert (siehe Übergabe). created_tenant_id wird derzeit nirgends gelesen;
--   sichtbar ändert sich nichts. Wiederholbar.

UPDATE customer_contacts c
JOIN tenant_operation_primary p ON p.id=1
JOIN translogica_import_log l ON l.row_id=c.id AND l.table_name='customer_contacts' AND l.action='insert' AND l.tenant_id<>p.tenant_id
SET c.created_tenant_id=l.tenant_id
WHERE c.created_tenant_id=p.tenant_id;

UPDATE customer_master_audit a
JOIN tenant_operation_primary p ON p.id=1
JOIN translogica_import_runs ru ON ru.tenant_id<>p.tenant_id AND a.actor_id<=>ru.requested_by
  AND a.occurred_at BETWEEN ru.started_at AND ru.finished_at
JOIN translogica_import_log l ON l.run_id=ru.id AND l.row_id=a.entity_id
  AND l.table_name=CASE a.entity WHEN 'customer' THEN 'customers' WHEN 'contact' THEN 'customer_contacts' ELSE 'customer_addresses' END
SET a.tenant_id=ru.tenant_id
WHERE a.tenant_id=p.tenant_id;
