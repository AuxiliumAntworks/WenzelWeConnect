-- Equal visual clearance above/below the existing two-line 7-pt footer.
-- All Wenzel PDF template kinds with the original 8-pt/18-mm company block.
-- Preserve explicit custom positions/fonts, disabled blocks and historical PDFs.
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(t.pdf_cover_layout_json, '$.company_bottom_mm', 18.5),
    t.updated_at = CURRENT_TIMESTAMP
WHERE t.pdf_layout_key IS NOT NULL
  AND JSON_VALID(t.pdf_cover_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(t.pdf_cover_layout_json) THEN t.pdf_cover_layout_json ELSE '{}' END, '$.company_bottom_mm')) = '18'
  AND JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(t.pdf_cover_layout_json) THEN t.pdf_cover_layout_json ELSE '{}' END, '$.company_font_size_pt')) = '8'
  AND BINARY JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(t.pdf_cover_layout_json) THEN t.pdf_cover_layout_json ELSE '{}' END, '$.company_line_1')) = BINARY 'Wenzel Logistics GmbH'
  AND COALESCE(TRIM(JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(t.pdf_cover_layout_json) THEN t.pdf_cover_layout_json ELSE '{}' END, '$.company_line_3'))), '') <> '';
