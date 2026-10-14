-- Nutzerauftrag 13.10.2026: ausschließlich sichtbare Bezeichnungen.
-- IDs, Codes, Rechte, Zuordnungen, historische Angebote/Versanddaten bleiben unverändert.
-- Aktuellen Metadatenstand vor Anwendung sichern. Wiederholbar; keine DDL/Neuvergabe.
START TRANSACTION;

UPDATE roles
SET name = REPLACE(REPLACE(REPLACE(name, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer')
WHERE name LIKE '%Außendienst%';

UPDATE tenant_roles
SET name = REPLACE(REPLACE(REPLACE(name, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer')
WHERE name LIKE '%Außendienst%';

UPDATE wenzel_contact_roles
SET name = REPLACE(REPLACE(REPLACE(name, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer')
WHERE name LIKE '%Außendienst%';

UPDATE wenzel_contact_departments
SET name = REPLACE(REPLACE(REPLACE(name, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer')
WHERE name LIKE '%Außendienst%';

UPDATE permissions
SET name = REPLACE(REPLACE(REPLACE(name, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer'),
    description = REPLACE(REPLACE(REPLACE(description, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer')
WHERE name LIKE '%Außendienst%' OR description LIKE '%Außendienst%';

UPDATE offer_settings
SET label = REPLACE(REPLACE(REPLACE(label, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer'),
    description = REPLACE(REPLACE(REPLACE(description, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer')
WHERE label LIKE '%Außendienst%' OR description LIKE '%Außendienst%';

UPDATE offer_block_categories
SET description = REPLACE(REPLACE(REPLACE(description, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer')
WHERE description LIKE '%Außendienst%';

UPDATE offer_blocks
SET description = REPLACE(REPLACE(REPLACE(description, 'Außendienstes', 'Kundenbetreuers'), 'Außendienste', 'Kundenbetreuer'), 'Außendienst', 'Kundenbetreuer')
WHERE description LIKE '%Außendienst%';

-- Nur den bisherigen Standard-Badge umbenennen; individuelle Mailtexte unverändert.
UPDATE offer_settings SET setting_value = 'Kundenbetreuer'
WHERE setting_key = 'offer_sales_reminder_eyebrow' AND BINARY setting_value = BINARY 'Außendienst';

-- Versionierte Mandantenvorlagen: vorher/nachher atomar protokollieren.
INSERT INTO tenant_mail_template_audit (tenant_id, actor_id, before_values, after_values)
SELECT tenant_id, NULL, values_json, JSON_SET(values_json, '$.offer_sales_reminder_eyebrow', 'Kundenbetreuer')
FROM tenant_mail_templates
WHERE BINARY JSON_UNQUOTE(JSON_EXTRACT(values_json, '$.offer_sales_reminder_eyebrow')) = BINARY 'Außendienst'
FOR UPDATE;
UPDATE tenant_mail_templates
SET values_json = JSON_SET(values_json, '$.offer_sales_reminder_eyebrow', 'Kundenbetreuer'), revision = revision + 1, updated_by = NULL, updated_at = CURRENT_TIMESTAMP(6)
WHERE BINARY JSON_UNQUOTE(JSON_EXTRACT(values_json, '$.offer_sales_reminder_eyebrow')) = BINARY 'Außendienst';
COMMIT;
