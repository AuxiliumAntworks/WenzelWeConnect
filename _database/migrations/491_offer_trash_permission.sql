-- Nutzerentscheidung 09.11.2026: Das Angebots-Löschrecht (Papierkorb verschieben, ansehen,
-- wiederherstellen) erhält einen eigenen neuen Schlüssel offers.trash. Die bestehende,
-- bisher im Code ungenutzte Berechtigung offers.delete („Angebote löschen/stornieren“,
-- Grundrollen Innendienst/Disponent/Administrator) bleibt unverändert und gewährt den
-- Papierkorb nicht.
-- Auswirkung auf Bestandsdaten: neue Berechtigung offers.trash; die Zusatzrolle
-- offer_delete („Angebote löschen“, Migration 490) wird von offers.delete auf
-- offers.trash umgehängt (genau eine Zuordnung offer_delete→offers.delete entfällt).
-- Andere Rollen bleiben unverändert. Wiederholbar.

INSERT INTO permissions (code,name,description,category,created_at,updated_at)
SELECT 'offers.trash','Angebote löschen (Papierkorb)','Angebote in den Papierkorb verschieben, den Angebots-Papierkorb ansehen und Angebote wiederherstellen. Angebotsrechte bleiben zusätzlich erforderlich.','offers',NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code='offers.trash');

INSERT INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='offers.trash'
WHERE r.code='offer_delete'
AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id=r.id AND rp.permission_id=p.id);

DELETE rp FROM role_permissions rp
JOIN roles r ON r.id=rp.role_id AND r.code='offer_delete'
JOIN permissions p ON p.id=rp.permission_id AND p.code='offers.delete';
