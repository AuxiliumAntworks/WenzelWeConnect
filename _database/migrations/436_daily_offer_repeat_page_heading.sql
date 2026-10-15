-- Correct the original 20-pt upper number default, then repeat the heading on Wenzel daily offers.
-- Keep deliberate template choices, other tenants, historical PDFs and all business data intact.
SET @daily_heading_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(t.pdf_cover_layout_json,
        '$.heading_top_number_font_size_pt', 12, '$.heading_top_case', 'upper'),
    t.updated_at = CURRENT_TIMESTAMP
WHERE t.pdf_layout_key = 'daily'
  AND JSON_VALID(t.pdf_cover_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(t.pdf_cover_layout_json, '$.layout')) = 'heading_top'
  AND (JSON_EXTRACT(t.pdf_cover_layout_json, '$.heading_top_number_font_size_pt') IS NULL
       OR JSON_EXTRACT(t.pdf_cover_layout_json, '$.heading_top_number_font_size_pt') = 20)
  AND JSON_EXTRACT(t.pdf_cover_layout_json, '$.heading_top_case') IS NULL;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(t.pdf_cover_layout_json, '$.repeat_heading_pages', 'all_pages'),
    t.updated_at = CURRENT_TIMESTAMP
WHERE t.pdf_layout_key = 'daily'
  AND JSON_VALID(t.pdf_cover_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(t.pdf_cover_layout_json, '$.layout')) = 'heading_top'
  AND JSON_CONTAINS_PATH(t.pdf_cover_layout_json, 'one', '$.repeat_heading_pages') = 0;
SET SESSION innodb_lock_wait_timeout = @daily_heading_lock_wait;
