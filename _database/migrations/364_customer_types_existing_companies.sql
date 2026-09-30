-- Initiale Einordnung des Kundenbestands nach Migration 363.
-- Bereits ausdrücklich gepflegte Kundenarten bleiben erhalten.
UPDATE customers
SET customer_type_code = 'company'
WHERE customer_type_code IS NULL OR TRIM(customer_type_code) = '';
