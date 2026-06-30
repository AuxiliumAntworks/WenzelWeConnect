-- v1233: Kundenspezifische Standard-Zuständigkeiten für Angebote
ALTER TABLE customers
  ADD COLUMN IF NOT EXISTS default_processor_contact_id INT UNSIGNED NULL AFTER internal_note,
  ADD COLUMN IF NOT EXISTS default_sales_contact_id INT UNSIGNED NULL AFTER default_processor_contact_id;

ALTER TABLE customers
  ADD INDEX IF NOT EXISTS idx_customers_default_processor_contact (default_processor_contact_id),
  ADD INDEX IF NOT EXISTS idx_customers_default_sales_contact (default_sales_contact_id);
