-- v1332: Gesellschaftsbeziehungen über direkte Muttergesellschaft
-- Gespeichert wird ausschließlich die direkte Parent-Child-Zuordnung.
-- Tochter-, Schwester-, Enkel- und weitere Konzernbeziehungen werden daraus abgeleitet.

ALTER TABLE customers
  ADD COLUMN IF NOT EXISTS parent_customer_id INT UNSIGNED NULL;

ALTER TABLE customers
  ADD INDEX IF NOT EXISTS idx_customers_parent_customer (parent_customer_id);
