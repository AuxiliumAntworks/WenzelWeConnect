-- Sysadmins may administer action permissions without a tenant membership.
-- Keep actor referential integrity against the global user account.
ALTER TABLE tenant_action_permission_audit
 DROP FOREIGN KEY tenant_action_permission_audit_ibfk_2,
 ADD CONSTRAINT fk_tenant_action_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT;
