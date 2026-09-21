ALTER TABLE app_tenants
 ADD entry_domain VARCHAR(253) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD UNIQUE KEY uq_app_tenants_entry_domain(entry_domain);
UPDATE app_tenants SET entry_domain='weconnect.wenzel-logistics.com' WHERE code='wenzel';
UPDATE app_tenants SET entry_domain='weconnect.global-mind.at' WHERE code='globalmind';
