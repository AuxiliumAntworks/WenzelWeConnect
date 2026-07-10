-- v1435: Serverseitige BMD-UID-Importlaeufe mit Fortschritt und Zeilenprotokoll.

CREATE TABLE IF NOT EXISTS `address0_bmd_uid_import_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `status` VARCHAR(32) NOT NULL DEFAULT 'running',
  `source_file` VARCHAR(1024) NOT NULL,
  `source_sha1` CHAR(40) NULL,
  `total_candidates` INT UNSIGNED NOT NULL DEFAULT 0,
  `processed_candidates` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `skipped_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `error_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `next_offset` INT UNSIGNED NOT NULL DEFAULT 0,
  `error_message` TEXT NULL,
  `started_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bmd_uid_runs_status` (`status`,`created_at`),
  KEY `idx_bmd_uid_runs_sha1` (`source_sha1`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `address0_bmd_uid_import_rows` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_id` BIGINT UNSIGNED NOT NULL,
  `source_row_number` INT UNSIGNED NULL,
  `uid_number` VARCHAR(64) NULL,
  `bmd_name` VARCHAR(255) NULL,
  `bmd_debitor_number` VARCHAR(80) NULL,
  `customer_id` INT UNSIGNED NULL,
  `row_status` VARCHAR(32) NOT NULL,
  `message` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bmd_uid_rows_run` (`run_id`,`id`),
  KEY `idx_bmd_uid_rows_status` (`run_id`,`row_status`),
  KEY `idx_bmd_uid_rows_uid` (`uid_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
