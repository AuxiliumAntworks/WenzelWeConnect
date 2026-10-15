-- Deploy the compatible renderer, validator and settings form before applying.
-- Only initialize the requested Wenzel annual cover; preserve explicit values.
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(t.pdf_cover_layout_json, '$.customer_logo_gap_mm', 15),
    t.updated_at = CURRENT_TIMESTAMP
WHERE t.pdf_layout_key = 'annual'
  AND JSON_VALID(t.pdf_cover_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(t.pdf_cover_layout_json, '$.layout')) = 'stacked'
  AND JSON_UNQUOTE(JSON_EXTRACT(t.pdf_cover_layout_json, '$.section_style')) = 'labeled'
  AND JSON_CONTAINS_PATH(t.pdf_cover_layout_json, 'one', '$.customer_logo_gap_mm') = 0;
