-- 559_sales_assignment_requests_tenant.sql
-- Nutzerentscheidung Z2 (26.11.2026, Paket B-II-b Kundenansichten, Teilpaket 4): Kundenbetreuer-Änderungsanfragen
-- werden mandantenfähig. Jede Anfrage erhält den Mandanten, dessen Kundenbetreuer sie betrifft.
-- Auswirkung auf Bestandsdaten: neue Spalte tenant_id (NULL erlaubt) und Index. Bestehende Anfragen ohne Mandant werden
-- dem Bestandsmandanten zugeordnet (Kundenanfragen; Angebotsanfragen nach dem Mandanten des Angebots, sonst
-- Bestandsmandant). Live 26.11.2026: 4 Kundenanfragen, vorher gesichert. Sonst keine Änderung. Wiederholbar.
ALTER TABLE sales_assignment_requests ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL AFTER entity_id;
ALTER TABLE sales_assignment_requests ADD INDEX IF NOT EXISTS idx_sales_request_tenant (tenant_id, status);

UPDATE sales_assignment_requests r
JOIN tenant_operation_primary p ON p.id = 1
LEFT JOIN offers o ON r.entity_type = 'offer' AND o.id = r.entity_id
SET r.tenant_id = COALESCE(o.tenant_id, p.tenant_id)
WHERE r.tenant_id IS NULL;
