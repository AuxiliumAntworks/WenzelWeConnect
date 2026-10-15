-- Requires 433. Only the default wording of Wenzel annual templates is seeded.
-- Existing offer data, captured PDF states and explicit template labels are preserved.
SET @annual_label_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_contact_defaults_json=JSON_SET(COALESCE(t.pdf_contact_defaults_json,'{}'),
    '$.processor_label','Zuständige Kontaktperson für dieses Angebot'),
    t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='annual'
  AND JSON_CONTAINS_PATH(COALESCE(t.pdf_contact_defaults_json,'{}'),'one','$.processor_label')=0;
SET SESSION innodb_lock_wait_timeout = @annual_label_lock_wait;
