-- Schema-only fixture (SHOW CREATE TABLE, production, read-only 26.11.2026) for tenant_gm3b_legacy_values_mariadb_test.php.
-- Contains no data and no secrets. Used only against isolated synthetic test databases.
DROP TABLE IF EXISTS `tenant_offer_numbering_defaults`;
CREATE TABLE `tenant_offer_numbering_defaults` (
  `tenant_id` int(10) unsigned NOT NULL,
  `values_json` longtext NOT NULL CHECK (json_valid(`values_json`)),
  `revision` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `design_settings`;
CREATE TABLE `design_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_type` enum('color','font','text','number','file','json') NOT NULL DEFAULT 'text',
  `label` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
