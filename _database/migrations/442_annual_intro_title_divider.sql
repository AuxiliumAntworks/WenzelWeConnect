-- Annual introduction: hide offer title and sales contact, separate metadata and introductory text.
-- Only initialize missing settings; preserve gaps and later user choices.
SET @annual_intro_divider_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_intro_layout_json=JSON_INSERT(t.pdf_intro_layout_json,
    '$.title_display','hide','$.text_divider','line','$.sales_contact_display','hide'), t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='annual'
  AND JSON_VALID(t.pdf_intro_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(t.pdf_intro_layout_json,'$.layout'))='metadata'
  AND JSON_CONTAINS_PATH(t.pdf_intro_layout_json,'all','$.title_display','$.text_divider','$.sales_contact_display')=0;
SET SESSION innodb_lock_wait_timeout = @annual_intro_divider_lock_wait;
