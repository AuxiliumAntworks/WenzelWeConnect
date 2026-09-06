CREATE TABLE IF NOT EXISTS transport_vehicles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    vehicle_type VARCHAR(20) NOT NULL,
    length_cm DECIMAL(8,2) NOT NULL,
    width_cm DECIMAL(8,2) NOT NULL,
    height_cm DECIMAL(8,2) NOT NULL,
    payload_kg DECIMAL(10,2) NOT NULL,
    rear_height_cm DECIMAL(8,2) NOT NULL,
    rear_width_cm DECIMAL(8,2) NOT NULL,
    side_height_cm DECIMAL(8,2) NOT NULL,
    side_width_cm DECIMAL(8,2) NOT NULL,
    notes TEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_transport_vehicles_active (is_active,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code,name,description,category,created_at,updated_at)
VALUES ('transport.manage','Transportverwaltung','Trailer und Anhänger anlegen, bearbeiten und deaktivieren.','transport',NOW(),NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),category=VALUES(category),updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='transport.manage'
WHERE r.code IN ('admin','superadmin','sysadmin');
