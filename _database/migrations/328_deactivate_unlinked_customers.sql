-- Einmalige Bestandsbereinigung: Jede vorhandene Verknüpfung zählt,
-- unabhängig von Status, Archivierung oder Ausblendung des Vorgangs/Kontakts.
UPDATE customers
SET status = 'inactive', updated_at = CURRENT_TIMESTAMP
WHERE status = 'active'
  AND NOT EXISTS (SELECT 1 FROM offers WHERE offers.customer_id = customers.id)
  AND NOT EXISTS (SELECT 1 FROM leads WHERE leads.customer_id = customers.id)
  AND NOT EXISTS (SELECT 1 FROM tenders WHERE tenders.customer_id = customers.id)
  AND NOT EXISTS (SELECT 1 FROM customer_contacts WHERE customer_contacts.customer_id = customers.id);
