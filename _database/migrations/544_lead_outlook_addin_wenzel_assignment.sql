-- Migration 544: Drei unzugeordnete Outlook-Add-in-Leads dem Bestandsmandanten Wenzel zuordnen
-- Nutzerauftrag 25.11.2026 (_manual/leads-globalmind-aktivierungspruefung.md): Vor der Lead-Aktivierung für
-- Global Mind die drei Leads ohne Mandant (IDs 1086, 1088, 1134, Quelle outlook_addin, angelegt 05.11. und
-- 10.11.2026) Wenzel zuordnen. Nutzerentscheidung: „Alle Wenzel“.
-- Zweck: einmalige Datenkorrektur; leads.tenant_id für genau diese drei IDs auf den Mandanten mit Code „wenzel“.
-- Auswirkung auf Bestandsdaten: nur diese drei Zeilen und nur, solange tenant_id noch NULL ist. Bereits
-- zugeordnete Leads, andere IDs und updated_at bleiben unverändert. Gibt es keinen eindeutigen Mandanten „wenzel“,
-- ändert die Anweisung nichts. Verträglich mit dem laufenden Code (Schalter TENANT_LEAD_WORKFLOWS aus).
-- Wiederholbar: zweiter Lauf findet keine Zeile mit tenant_id IS NULL mehr.
SET @wc_lead_addin_wenzel_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

UPDATE leads l
JOIN (SELECT MIN(id) AS tenant_id FROM app_tenants WHERE code='wenzel' HAVING COUNT(*)=1) w
SET l.tenant_id=w.tenant_id, l.updated_at=l.updated_at
WHERE l.id IN (1086,1088,1134) AND l.tenant_id IS NULL;

SET SESSION lock_wait_timeout=@wc_lead_addin_wenzel_lock_wait;
