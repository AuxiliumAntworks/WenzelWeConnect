-- Zusatzfunktion über die vorhandene Rollenzuordnung im Benutzer vergeben.
INSERT INTO permissions (code,name,description,category,created_at,updated_at)
SELECT 'tenders.sales_potential','Ausschreibungs-Umsatzplanung','Erwartetes Umsatzpotenzial mit Zeitraum und Abschlusswahrscheinlichkeit sehen und bearbeiten. Ausschreibungsrechte bleiben zusätzlich erforderlich.','tenders',NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code='tenders.sales_potential');

INSERT INTO roles (code,name,description,is_system,created_at,updated_at)
SELECT 'tender_sales_potential','Ausschreibungs-Umsatzplanung','Zusatzfunktion: Umsatzpotenzial und Abschlusswahrscheinlichkeit in Ausschreibungen sehen und bearbeiten.',0,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='tender_sales_potential');

INSERT INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='tenders.sales_potential'
WHERE r.code IN ('sales_external','tender_sales_potential')
AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id=r.id AND rp.permission_id=p.id);
