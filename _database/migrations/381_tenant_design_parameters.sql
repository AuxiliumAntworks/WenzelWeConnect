-- Additive storage for the five design administration/preview pages only.
-- No globals, historical PDFs, grants or operative release flags are changed.
CREATE TABLE IF NOT EXISTS tenant_design_parameter_profiles (
 scope_id INT UNSIGNED NOT NULL PRIMARY KEY,
 values_json LONGTEXT NOT NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT chk_design_parameter_json CHECK (JSON_VALID(values_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_design_parameter_history (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 scope_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 before_values LONGTEXT NOT NULL,
 after_values LONGTEXT NOT NULL,
 reason VARCHAR(190) NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY scope_history (scope_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_design_parameter_assets (
 sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 mime_type VARCHAR(100) NOT NULL,
 file_name VARCHAR(190) NOT NULL,
 contents LONGBLOB NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_design_parameter_import (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 wenzel_tenant_id INT UNSIGNED NOT NULL,
 source_sha256 CHAR(64) CHARACTER SET ascii NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
