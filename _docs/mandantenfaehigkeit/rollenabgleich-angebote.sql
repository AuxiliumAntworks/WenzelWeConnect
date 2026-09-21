-- Nur lesend; keine Benutzer, Kennwörter oder Zugangsdaten.
-- Eine Zeile pro Rolle und relevantem Recht; NULL bedeutet kein passendes Recht.
-- Alle Ergebniszeilen/Paginierung erfassen; keine GROUP_CONCAT-Kürzung.
SELECT r.id AS role_id, r.code AS role_code, r.name AS role_name,
       r.is_system, p.code AS permission_code
FROM roles r
LEFT JOIN role_permissions rp ON rp.role_id = r.id
  AND rp.permission_id IN (
    SELECT id FROM permissions
    WHERE code LIKE 'offers.%'
       OR code IN ('customers.view', 'customers.notes', 'backend.access')
  )
LEFT JOIN permissions p ON p.id = rp.permission_id
ORDER BY r.id, p.code;
