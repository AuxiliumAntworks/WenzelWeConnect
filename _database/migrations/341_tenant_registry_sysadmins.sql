-- Explicit initial registry grant requested for existing active Sysadmins.
-- Same role identification as Auth::isSysadmin(); no operative tenant grants.
INSERT INTO tenant_registry_administrators (user_id)
SELECT DISTINCT u.id
FROM users u
JOIN user_roles ur ON ur.user_id = u.id
JOIN roles r ON r.id = ur.role_id
WHERE u.status = 'active'
  AND (LOWER(r.code) = 'sysadmin' OR LOWER(r.name) = 'sysadmin')
  AND NOT EXISTS (
      SELECT 1 FROM tenant_registry_administrators a WHERE a.user_id = u.id
  );
