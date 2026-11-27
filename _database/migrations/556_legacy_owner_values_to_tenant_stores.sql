-- 556_legacy_owner_values_to_tenant_stores.sql
-- Nutzerentscheidungen GM-3b (26.11.2026, Konzept Grundmandant, Abschnitt 9): Wenzel (Bestandsmandant, tenant_operation_primary)
-- erhält seine heute wirksamen Werte als eigene Mandantenwerte, damit Wenzel später ohne Änderung der Ausgabe aus seinen
-- Mandantenspeichern lesen kann.
--   * Designprofil des Bestandsmandanten: die 4 live abweichenden Werte werden auf den heute wirksamen Wert gesetzt
--     (pdf_footer_left_template ohne die am 10.11.2026 ergänzte Ust-Zeile, lead_pdf_margin_left/right_mm 15 mm,
--     customer_document_meta_rows nur Zeilenende) und das fehlende color_card_circle aus design_settings ergänzt.
--   * Newsletter-Gestaltung: die 12 Wenzel-Werte aus offer_settings werden in tenant_newsletter_settings übernommen
--     (nur fehlende Einträge; Versandlimits bleiben global).
-- Auswirkung auf Bestandsdaten: nur Designprofil des Bestandsmandanten (vorher gesichert) und neue Einträge in
-- tenant_newsletter_settings; offer_settings bleibt unverändert. Wirkt heute nicht auf die Ausgabe (Wenzel liest diese
-- Werte noch nicht bzw. Newsletter-Mandantenmodus ist nicht aktiv).
-- Wiederholbar: Bedingung je Wert auf Abweichung; INSERT IGNORE.
UPDATE tenant_design_parameter_profiles p
JOIN tenant_operation_primary t ON t.id = 1 AND p.scope_id = t.tenant_id
JOIN offer_settings s ON s.setting_key = 'pdf_footer_left_template' AND s.is_active = 1
SET p.values_json = JSON_SET(p.values_json, '$.pdf_footer_left_template', s.setting_value), p.revision = p.revision + 1
WHERE NOT (JSON_UNQUOTE(JSON_EXTRACT(p.values_json, '$.pdf_footer_left_template')) <=> s.setting_value);

UPDATE tenant_design_parameter_profiles p
JOIN tenant_operation_primary t ON t.id = 1 AND p.scope_id = t.tenant_id
JOIN offer_settings s ON s.setting_key = 'lead_pdf_margin_left_mm' AND s.is_active = 1
SET p.values_json = JSON_SET(p.values_json, '$.lead_pdf_margin_left_mm', s.setting_value), p.revision = p.revision + 1
WHERE NOT (JSON_UNQUOTE(JSON_EXTRACT(p.values_json, '$.lead_pdf_margin_left_mm')) <=> s.setting_value);

UPDATE tenant_design_parameter_profiles p
JOIN tenant_operation_primary t ON t.id = 1 AND p.scope_id = t.tenant_id
JOIN offer_settings s ON s.setting_key = 'lead_pdf_margin_right_mm' AND s.is_active = 1
SET p.values_json = JSON_SET(p.values_json, '$.lead_pdf_margin_right_mm', s.setting_value), p.revision = p.revision + 1
WHERE NOT (JSON_UNQUOTE(JSON_EXTRACT(p.values_json, '$.lead_pdf_margin_right_mm')) <=> s.setting_value);

UPDATE tenant_design_parameter_profiles p
JOIN tenant_operation_primary t ON t.id = 1 AND p.scope_id = t.tenant_id
JOIN offer_settings s ON s.setting_key = 'customer_document_meta_rows' AND s.is_active = 1
SET p.values_json = JSON_SET(p.values_json, '$.customer_document_meta_rows', s.setting_value), p.revision = p.revision + 1
WHERE NOT (JSON_UNQUOTE(JSON_EXTRACT(p.values_json, '$.customer_document_meta_rows')) <=> s.setting_value);

UPDATE tenant_design_parameter_profiles p
JOIN tenant_operation_primary t ON t.id = 1 AND p.scope_id = t.tenant_id
JOIN design_settings s ON s.setting_key = 'color_card_circle'
SET p.values_json = JSON_SET(p.values_json, '$.color_card_circle', s.setting_value), p.revision = p.revision + 1
WHERE NOT (JSON_UNQUOTE(JSON_EXTRACT(p.values_json, '$.color_card_circle')) <=> s.setting_value);

INSERT IGNORE INTO tenant_newsletter_settings(tenant_id, setting_key, setting_value)
SELECT t.tenant_id, s.setting_key, s.setting_value
FROM offer_settings s
JOIN tenant_operation_primary t ON t.id = 1
WHERE s.is_active = 1 AND s.setting_value IS NOT NULL AND s.setting_key IN (
    'newsletter_column_gap','newsletter_company_presentation_body','newsletter_company_presentation_subject',
    'newsletter_footer_text','newsletter_header_text','newsletter_header_title','newsletter_info_footer_text',
    'newsletter_info_header_text','newsletter_mail_width','newsletter_queue_status_recipient_email',
    'newsletter_show_logo','newsletter_two_column_background_color');
