-- Additive official tariff history. No tenant corrections or historical calculations are changed.
CREATE TABLE IF NOT EXISTS official_toll_tariff_versions (
    source_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    version_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload_json LONGTEXT NOT NULL CHECK (JSON_VALID(payload_json)),
    evidence_json LONGTEXT NOT NULL CHECK (JSON_VALID(evidence_json)),
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (source_id,version_sha),
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS official_toll_tariff_sources (
    source_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    version_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    last_status VARCHAR(20) NOT NULL,
    last_error VARCHAR(500) NULL,
    checked_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    successful_at DATETIME(6) NULL,
    FOREIGN KEY (source_id,version_sha) REFERENCES official_toll_tariff_versions(source_id,version_sha) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS official_toll_tariff_audit (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    previous_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    version_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    result VARCHAR(20) NOT NULL,
    error_message VARCHAR(500) NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX (source_id,id),
    FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
