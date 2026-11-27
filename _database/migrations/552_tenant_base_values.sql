-- 552_tenant_base_values.sql
-- Nutzerauftrag/-entscheidungen 25.–26.11.2026 (Konzept Grundmandant, Paket GM-2, G1/G3, GM2-1..GM2-5):
-- Grundwerte des neutralen Grundmandanten („Mandant 0“) für die Startwerte neuer Mandanten.
--   * Neue Tabelle tenant_base_values (Bereich → Werte) für Bereiche ohne vorhandenen Grundwert-Speicher:
--     offer_templates (Standardangebot, Jahresofferte, Tagespreisofferte ohne Briefpapier), text_templates,
--     warehouse_catalog (Leistungen, Modularten, Einheiten, Lagerarten; Standorte leer) und cooperation_intro.
--     Einmalig befüllt aus dem heutigen Stand des Bestandsmandanten (tenant_operation_primary); Deckblattzeilen
--     company_line_1/2 der Vorlagen leer (GM2-2). Vorhandene Bereiche werden nie überschrieben (INSERT IGNORE).
--   * Design-Grundwert (tenant_design_parameter_profiles, scope 0): die 5 Felder mit Wenzel-Text werden geleert
--     (GM2-1): admin_footer_company_name, customer_document_sender_line, customer_portal_footer_label,
--     customer_portal_footer_website_url, customer_portal_footer_imprint_url. Wirkt sofort für Mandanten ohne eigenen
--     Wert (GM2-3: Global Mind, WeCombi); Wenzel hat eigene Werte und bleibt unverändert.
--   * Einrichtungsvorlagen: neue Spalte tenant_setup_templates.is_offered; „wenzel-initial“ wird bei der
--     Mandantenanlage nicht mehr angeboten (GM2-5). Datensatz bleibt.
-- Auswirkung auf Bestandsdaten: nur die genannten 5 Werte im Design-Grundwert (vorher gesichert) und is_offered von
-- „wenzel-initial“. Keine Änderung an Angeboten, Vorlagen, Textvorlagen oder Mandantenwerten.
-- Wiederholbar: CREATE TABLE/ADD COLUMN IF NOT EXISTS, INSERT IGNORE, idempotente JSON_SET/UPDATE.
CREATE TABLE IF NOT EXISTS tenant_base_values (
    area VARCHAR(40) NOT NULL PRIMARY KEY,
    values_json LONGTEXT NOT NULL CHECK (JSON_VALID(values_json)),
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tenant_base_values(area,values_json)
SELECT 'offer_templates', COALESCE(JSON_ARRAYAGG(JSON_OBJECT(
    'source_id', t.id, 'name', t.name, 'description', t.description, 'template_type', t.template_type,
    'intro_text', t.intro_text, 'footer_text', t.footer_text, 'terms_text', t.terms_text,
    'is_default', t.is_default, 'is_active', t.is_active, 'pdf_layout_key', t.pdf_layout_key,
    'pdf_cover_intro_mode', t.pdf_cover_intro_mode,
    'pdf_cover_layout_json', IF(JSON_VALID(t.pdf_cover_layout_json),
        JSON_REPLACE(t.pdf_cover_layout_json,'$.company_line_1','','$.company_line_2',''), t.pdf_cover_layout_json),
    'pdf_intro_layout_json', t.pdf_intro_layout_json, 'pdf_company_section_enabled', t.pdf_company_section_enabled,
    'pdf_contact_blocks_mode', t.pdf_contact_blocks_mode, 'pdf_sales_order_mail_default', t.pdf_sales_order_mail_default,
    'pdf_sales_order_mail_position', t.pdf_sales_order_mail_position, 'pdf_contact_defaults_json', t.pdf_contact_defaults_json,
    'pdf_intro_content', t.pdf_intro_content, 'pdf_interleaf_title_size_pt', t.pdf_interleaf_title_size_pt
) ORDER BY t.id), JSON_ARRAY())
FROM offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN tenant_operation_primary p ON p.id=1 AND r.owner_tenant_id=p.tenant_id;

INSERT IGNORE INTO tenant_base_values(area,values_json)
SELECT 'text_templates', COALESCE(JSON_ARRAYAGG(JSON_OBJECT(
    'source_id', t.id, 'block_id', t.block_id, 'title', t.title, 'freight_type', t.freight_type, 'content', t.content,
    'text_align', t.text_align, 'is_default', t.is_default, 'is_active', t.is_active, 'sort_order', t.sort_order
) ORDER BY t.id), JSON_ARRAY())
FROM offer_text_templates t
JOIN tenant_offer_resources r ON r.resource_kind='text_template' AND r.resource_id=t.id
JOIN tenant_operation_primary p ON p.id=1 AND r.owner_tenant_id=p.tenant_id;

INSERT IGNORE INTO tenant_base_values(area,values_json)
SELECT 'warehouse_catalog', JSON_OBJECT(
    'services_json', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(w.values_json,'$.services_json')),'[]'),
    'module_types_text', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(w.values_json,'$.module_types_text')),''),
    'unit_options_text', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(w.values_json,'$.unit_options_text')),''),
    'storage_types_text', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(w.values_json,'$.storage_types_text')),''),
    'locations_json', '[]', 'external_locations_json', '[]')
FROM tenant_warehouse_catalogs w JOIN tenant_operation_primary p ON p.id=1 AND w.tenant_id=p.tenant_id;

INSERT IGNORE INTO tenant_base_values(area,values_json)
SELECT 'cooperation_intro', JSON_OBJECT('template_text', c.template_text)
FROM tenant_cooperation_intro_settings c JOIN tenant_operation_primary p ON p.id=1 AND c.tenant_id=p.tenant_id;

UPDATE tenant_design_parameter_profiles
SET values_json = JSON_SET(values_json,
        '$.admin_footer_company_name','', '$.customer_document_sender_line','',
        '$.customer_portal_footer_label','', '$.customer_portal_footer_website_url','',
        '$.customer_portal_footer_imprint_url',''),
    revision = revision + 1
WHERE scope_id=0 AND (
    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(values_json,'$.admin_footer_company_name')),'')<>''
    OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(values_json,'$.customer_document_sender_line')),'')<>''
    OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(values_json,'$.customer_portal_footer_label')),'')<>''
    OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(values_json,'$.customer_portal_footer_website_url')),'')<>''
    OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(values_json,'$.customer_portal_footer_imprint_url')),'')<>'');

ALTER TABLE tenant_setup_templates ADD COLUMN IF NOT EXISTS is_offered TINYINT(1) NOT NULL DEFAULT 1;
UPDATE tenant_setup_templates SET is_offered=0 WHERE code='wenzel-initial' AND is_offered<>0;
