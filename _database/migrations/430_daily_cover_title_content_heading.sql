-- Only daily templates receive the requested title presentation. Explicit choices survive reruns.
-- Deploy the complete PHP package first; no DDL and no historical document changes.
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(COALESCE(NULLIF(pdf_cover_layout_json, ''), '{}'),
    '$.title_presentation', 'content_heading'), t.updated_at = CURRENT_TIMESTAMP
WHERE pdf_layout_key = 'daily'
  AND JSON_VALID(COALESCE(NULLIF(pdf_cover_layout_json, ''), '{}'))
  AND JSON_CONTAINS_PATH(COALESCE(NULLIF(pdf_cover_layout_json, ''), '{}'), 'one', '$.title_presentation') = 0;
