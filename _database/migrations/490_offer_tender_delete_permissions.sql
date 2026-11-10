-- Nutzerauftrag 09.11.2026: Benutzer können berechtigt werden, Angebote bzw. Ausschreibungen
-- zu löschen (in den Papierkorb verschieben, Papierkorb ansehen, wiederherstellen).
-- Vergabe über zwei Zusatzrollen in der vorhandenen Rollenauswahl des Benutzers.
-- Auswirkung auf Bestandsdaten: rein additiv (2 Berechtigungen, 2 Rollen, 2 Zuordnungen).
-- Bestehende Rollen und Benutzer erhalten bewusst keine Vorbelegung (Nutzerentscheidung
-- 09.11.2026). Superadmins und aktive Sysadmins haben das Recht automatisch über die
-- bestehende Rechteprüfung. Wiederholbar.

INSERT INTO permissions (code,name,description,category,created_at,updated_at)
SELECT 'offers.delete','Angebote löschen','Angebote in den Papierkorb verschieben, den Angebots-Papierkorb ansehen und Angebote wiederherstellen. Angebotsrechte bleiben zusätzlich erforderlich.','offers',NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code='offers.delete');

INSERT INTO permissions (code,name,description,category,created_at,updated_at)
SELECT 'tenders.delete','Ausschreibungen löschen','Ausschreibungen in den Papierkorb verschieben, den Ausschreibungs-Papierkorb ansehen und Ausschreibungen wiederherstellen. Schreibrecht für Ausschreibungen im Mandanten bleibt zusätzlich erforderlich.','tenders',NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code='tenders.delete');

INSERT INTO roles (code,name,description,is_system,created_at,updated_at)
SELECT 'offer_delete','Angebote löschen','Zusatzfunktion: Angebote in den Papierkorb verschieben, Papierkorb ansehen und wiederherstellen.',0,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='offer_delete');

INSERT INTO roles (code,name,description,is_system,created_at,updated_at)
SELECT 'tender_delete','Ausschreibungen löschen','Zusatzfunktion: Ausschreibungen in den Papierkorb verschieben, Papierkorb ansehen und wiederherstellen.',0,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='tender_delete');

INSERT INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='offers.delete'
WHERE r.code='offer_delete'
AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id=r.id AND rp.permission_id=p.id);

INSERT INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='tenders.delete'
WHERE r.code='tender_delete'
AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id=r.id AND rp.permission_id=p.id);
