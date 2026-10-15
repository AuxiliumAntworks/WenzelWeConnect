-- Requires 433. Only the default wording of Wenzel daily templates is seeded.
-- Existing offer data, captured PDF states and explicit template labels are preserved.
SET @daily_cover_label_lock_wait = @@SESSION.innodb_lock_wait_timeout;
SET SESSION innodb_lock_wait_timeout = 5;
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id
JOIN app_tenants a ON a.id=r.owner_tenant_id AND a.code='wenzel'
SET t.pdf_contact_defaults_json=JSON_SET(COALESCE(t.pdf_contact_defaults_json,'{}'),
    '$.cover_processor_label','Verantwortliche(r)'),
    t.updated_at=CURRENT_TIMESTAMP
WHERE t.pdf_layout_key='daily'
  AND JSON_CONTAINS_PATH(COALESCE(t.pdf_contact_defaults_json,'{}'),'one','$.cover_processor_label')=0;
SET SESSION innodb_lock_wait_timeout = @daily_cover_label_lock_wait;
