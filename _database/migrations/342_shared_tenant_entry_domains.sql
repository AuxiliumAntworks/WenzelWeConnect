-- Mehrere Mandanten duerfen dieselbe Einstiegsdomain verwenden.
ALTER TABLE app_tenants
 DROP INDEX uq_app_tenants_entry_domain,
 ADD INDEX idx_app_tenants_entry_domain (entry_domain);
