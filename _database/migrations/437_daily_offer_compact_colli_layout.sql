-- Enable the compact Colli layout only for the existing Wenzel daily PDF template.
-- Explicit template choices survive reruns; annual templates and saved PDFs are untouched.
-- Deploy the complete PHP package before running this additive settings migration.
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(
    COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'),
    '$.colli_layout', 'compact'
), t.updated_at = CURRENT_TIMESTAMP
WHERE t.pdf_layout_key = 'daily'
  AND JSON_VALID(COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'))
  AND JSON_CONTAINS_PATH(COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'), 'one', '$.colli_layout') = 0;
