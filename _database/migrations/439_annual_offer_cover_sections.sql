-- Only existing Wenzel annual templates with stacked covers receive the requested sections.
-- Deploy all PHP files first. Explicit settings, other templates and stored PDFs survive reruns.
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(t.pdf_cover_layout_json, '$.section_style', 'labeled'),
    t.updated_at = CURRENT_TIMESTAMP
WHERE t.pdf_layout_key = 'annual'
  AND JSON_VALID(t.pdf_cover_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(t.pdf_cover_layout_json, '$.layout')) = 'stacked'
  AND JSON_CONTAINS_PATH(t.pdf_cover_layout_json, 'one', '$.section_style') = 0;
