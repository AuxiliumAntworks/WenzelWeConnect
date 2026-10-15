-- Annual introduction only; preserve explicit later choices and all offer data.
SET @annual_intro_payment_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_intro_layout_json=JSON_INSERT(t.pdf_intro_layout_json,'$.payment_terms_position','right'), t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='annual'
  AND JSON_VALID(t.pdf_intro_layout_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(t.pdf_intro_layout_json,'$.layout'))='metadata'
  AND JSON_CONTAINS_PATH(t.pdf_intro_layout_json,'one','$.payment_terms_position')=0;
SET SESSION innodb_lock_wait_timeout = @annual_intro_payment_lock_wait;
