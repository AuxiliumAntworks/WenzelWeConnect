CREATE TABLE IF NOT EXISTS sales_assignment_requests (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_key VARCHAR(32) NOT NULL,
            entity_type VARCHAR(20) NOT NULL,
            entity_id INT UNSIGNED NOT NULL,
            previous_sales_json TEXT NOT NULL,
            requested_contact_id INT UNSIGNED NULL,
            reason TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            requested_by INT UNSIGNED NOT NULL,
            notify_user_id INT UNSIGNED NULL,
            notification_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            notification_error TEXT NULL,
            decided_by INT UNSIGNED NULL,
            decision_note TEXT NULL,
            created_at DATETIME NOT NULL,
            decided_at DATETIME NULL,
            UNIQUE KEY uq_sales_request_key (request_key),
            KEY idx_sales_request_entity (entity_type,entity_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code,name,description,category,created_at,updated_at)
VALUES ('sales.assignments.edit','Außendienst-Zuordnungen ändern','Außendienst bei Kunden und Angeboten zuweisen, ändern oder entfernen.','customers',NOW(),NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),category=VALUES(category),updated_at=NOW();
-- Keine automatische Vergabe an Innendienst oder Admin-Rollen. Super-/Sysadmins haben Vollzugriff.
