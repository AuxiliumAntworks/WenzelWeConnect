CREATE TABLE IF NOT EXISTS change_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NULL,
  event_type VARCHAR(120) NOT NULL DEFAULT 'change.updated',
  entity_type VARCHAR(120) NULL,
  entity_id VARCHAR(190) NULL,
  table_name VARCHAR(120) NULL,
  record_id VARCHAR(190) NULL,
  url VARCHAR(500) NULL,
  method VARCHAR(12) NULL,
  ip_address VARCHAR(64) NULL,
  user_agent VARCHAR(500) NULL,
  before_data LONGTEXT NULL,
  after_data LONGTEXT NULL,
  changed_fields LONGTEXT NULL,
  meta_data LONGTEXT NULL,
  reverted_by INT UNSIGNED NULL,
  reverted_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_change_logs_entity (entity_type, entity_id),
  KEY idx_change_logs_table_record (table_name, record_id),
  KEY idx_change_logs_user_created (user_id, created_at),
  KEY idx_change_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code, name, description, category, created_at, updated_at)
VALUES ('logging.view','Protokollierung ansehen','Änderungsprotokolle und Systemaktivitäten ansehen.','system',NOW(),NOW()),
       ('logging.revert','Änderungen rückgängig machen','Snapshot-basierte Änderungen wiederherstellen.','system',NOW(),NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name), description=VALUES(description), category=VALUES(category), updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('logging.view','logging.revert') WHERE r.code IN ('superadmin','admin');
