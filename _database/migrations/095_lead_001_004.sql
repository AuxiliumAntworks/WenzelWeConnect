-- LEAD-001 bis LEAD-004: Leads, Typen/Stati, Kunden-/Angebotsbezug, automatische Mail-Leads
CREATE TABLE IF NOT EXISTS lead_types (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL,
 icon VARCHAR(60) NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS lead_statuses (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 100, is_closed TINYINT(1) NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS leads (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id INT UNSIGNED NOT NULL, customer_contact_id INT UNSIGNED NULL,
 offer_id INT UNSIGNED NULL, responsible_user_id INT UNSIGNED NOT NULL, created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 lead_type_code VARCHAR(40) NOT NULL, status_code VARCHAR(40) NOT NULL DEFAULT 'open', subject VARCHAR(255) NOT NULL,
 description LONGTEXT NULL, result_text LONGTEXT NULL, start_at DATETIME NULL, end_at DATETIME NULL, follow_up_at DATETIME NULL,
 completed_at DATETIME NULL, source VARCHAR(40) NOT NULL DEFAULT 'manual', source_reference VARCHAR(190) NULL, metadata_json LONGTEXT NULL,
 created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_leads_source_reference (source,source_reference), INDEX idx_leads_customer (customer_id,created_at), INDEX idx_leads_offer (offer_id),
 INDEX idx_leads_user (responsible_user_id,status_code,follow_up_at), INDEX idx_leads_type (lead_type_code), INDEX idx_leads_status (status_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO lead_types (code,name,icon,sort_order,is_active,created_at,updated_at) VALUES
('phone','Telefonat','receiver',10,1,NOW(),NOW()),('appointment','Termin','calendar',20,1,NOW(),NOW()),('mail','Mail','mail',30,1,NOW(),NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name),icon=VALUES(icon),sort_order=VALUES(sort_order),is_active=1,updated_at=NOW();
INSERT INTO lead_statuses (code,name,sort_order,is_closed,is_active,created_at,updated_at) VALUES
('open','Offen',10,0,1,NOW(),NOW()),('planned','Geplant',20,0,1,NOW(),NOW()),('completed','Erledigt',30,1,1,NOW(),NOW()),('cancelled','Abgesagt',40,1,1,NOW(),NOW()),('no_response','Keine Rückmeldung',50,0,1,NOW(),NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name),sort_order=VALUES(sort_order),is_closed=VALUES(is_closed),is_active=1,updated_at=NOW();
