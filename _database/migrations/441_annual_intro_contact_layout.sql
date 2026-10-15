-- User-approved annual introduction layout; only Wenzel, only existing metadata mode.
-- Existing gaps/title/text stay intact except the requested spacing between contact groups.
-- Explicit later choices survive reruns. No offers, contact assignments or archives are changed.
SET @annual_intro_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_intro_layout_json=JSON_SET(t.pdf_intro_layout_json,
    '$.contact_layout','grouped','$.contact_link_color','#477e8e','$.date_contact_gap_mm',6), t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='annual'
  AND JSON_VALID(t.pdf_intro_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(t.pdf_intro_layout_json,'$.layout'))='metadata'
  AND JSON_CONTAINS_PATH(t.pdf_intro_layout_json,'one','$.contact_layout')=0;
SET SESSION innodb_lock_wait_timeout = @annual_intro_lock_wait;
