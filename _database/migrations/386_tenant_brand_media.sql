-- Additive, tenant-separated branding contents. Legacy rows remain for historical references.
CREATE TABLE IF NOT EXISTS tenant_brand_media (
 scope_id INT UNSIGNED NOT NULL,
 sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mime_type VARCHAR(100) NOT NULL,
 file_name VARCHAR(190) NOT NULL,
 contents LONGBLOB NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(scope_id,sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_mail_header_logos (
 scope_id INT UNSIGNED NOT NULL,
 sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mime_type VARCHAR(100) NOT NULL,
 file_name VARCHAR(190) NOT NULL,
 contents LONGBLOB NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(scope_id,sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_brand_media_legacy_assignment (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 legacy_tenant_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
