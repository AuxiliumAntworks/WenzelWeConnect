-- Only Wenzel daily templates: retain explicit choices, other templates and historical PDFs.
-- Deploy the complete PHP package first. No DDL; safe to repeat.
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'),
    '$.validity_display', 'range'), t.updated_at = CURRENT_TIMESTAMP
WHERE t.pdf_layout_key = 'daily'
  AND JSON_VALID(COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'))
  AND JSON_CONTAINS_PATH(COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'), 'one', '$.validity_display') = 0;
