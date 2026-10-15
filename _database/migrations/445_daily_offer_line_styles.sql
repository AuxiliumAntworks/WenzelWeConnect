-- Opt in only the existing Wenzel daily template. Explicit choices survive reruns.
-- Upload the complete runtime package first. No archived PDF or offer is rewritten.
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_cover_layout_json=JSON_SET(COALESCE(NULLIF(t.pdf_cover_layout_json,''),'{}'),'$.metadata_line_style','01'),t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='daily'
AND JSON_VALID(COALESCE(NULLIF(t.pdf_cover_layout_json,''),'{}'))
AND JSON_CONTAINS_PATH(COALESCE(NULLIF(t.pdf_cover_layout_json,''),'{}'),'one','$.metadata_line_style')=0;

UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_cover_layout_json=JSON_SET(COALESCE(NULLIF(t.pdf_cover_layout_json,''),'{}'),'$.block_line_style','02'),t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='daily'
AND JSON_VALID(COALESCE(NULLIF(t.pdf_cover_layout_json,''),'{}'))
AND JSON_CONTAINS_PATH(COALESCE(NULLIF(t.pdf_cover_layout_json,''),'{}'),'one','$.block_line_style')=0;
