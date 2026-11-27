-- Schema-only fixture (SHOW CREATE TABLE, production, read-only 26.11.2026) for tenant_gm3a_leaks_mariadb_test.php.
-- Contains no data and no secrets. Used only against isolated synthetic test databases.
DROP TABLE IF EXISTS `offer_companies`;
CREATE TABLE `offer_companies` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(190) NOT NULL,
  `number_prefix` varchar(20) NOT NULL,
  `service_scope` varchar(30) NOT NULL DEFAULT 'all',
  `letterhead_path` varchar(500) DEFAULT NULL,
  `document_letterhead_path` varchar(500) DEFAULT NULL,
  `document_following_letterhead_path` varchar(500) DEFAULT NULL,
  `document_place` varchar(190) DEFAULT NULL,
  `sender_name` varchar(190) DEFAULT NULL,
  `sender_address` varchar(500) DEFAULT NULL,
  `signature_website_url` varchar(500) DEFAULT NULL,
  `signature_logo_url` varchar(500) DEFAULT NULL,
  `signature_address` varchar(500) DEFAULT NULL,
  `signature_extra` text DEFAULT NULL,
  `signature_phone` varchar(100) DEFAULT NULL,
  `signature_uid` varchar(100) DEFAULT NULL,
  `signature_company_register` varchar(190) DEFAULT NULL,
  `signature_court` varchar(190) DEFAULT NULL,
  `signature_legal_notes` text DEFAULT NULL,
  `signature_certifications` text DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 100,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `validity_revocable_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `validity_revocable_default` tinyint(1) NOT NULL DEFAULT 0,
  `validity_revocable_label` varchar(100) DEFAULT NULL,
  `validity_revocable_text` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_offer_companies_prefix` (`number_prefix`),
  KEY `idx_offer_companies_active` (`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `offer_settings`;
CREATE TABLE `offer_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` longtext DEFAULT NULL,
  `setting_type` varchar(50) NOT NULL DEFAULT 'text',
  `label` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `tenant_company_contacts`;
CREATE TABLE `tenant_company_contacts` (
  `tenant_id` int(10) unsigned NOT NULL,
  `central_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`central_json`)),
  `branches_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`branches_json`)),
  `revision` int(10) unsigned NOT NULL DEFAULT 0,
  `pdf_title` varchar(190) NOT NULL DEFAULT 'Firmenkontakt',
  `page_break_mode` varchar(20) NOT NULL DEFAULT 'none',
  PRIMARY KEY (`tenant_id`),
  CONSTRAINT `tenant_company_contacts_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
DROP TABLE IF EXISTS `tenant_company_contact_audit`;
CREATE TABLE `tenant_company_contact_audit` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` int(10) unsigned NOT NULL,
  `actor_id` int(10) unsigned NOT NULL,
  `before_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`before_values`)),
  `after_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`after_values`)),
  `occurred_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `tenant_id` (`tenant_id`,`id`),
  KEY `actor_id` (`actor_id`),
  CONSTRAINT `tenant_company_contact_audit_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`),
  CONSTRAINT `tenant_company_contact_audit_ibfk_2` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
DROP TABLE IF EXISTS `tenant_company_signatures`;
CREATE TABLE `tenant_company_signatures` (
  `tenant_id` int(10) unsigned NOT NULL,
  `company_id` int(10) unsigned NOT NULL,
  `values_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`values_json`)),
  PRIMARY KEY (`tenant_id`,`company_id`),
  KEY `company_id` (`company_id`),
  CONSTRAINT `tenant_company_signatures_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`),
  CONSTRAINT `tenant_company_signatures_ibfk_2` FOREIGN KEY (`company_id`) REFERENCES `offer_companies` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
DROP TABLE IF EXISTS `tenant_newsletter_settings`;
CREATE TABLE `tenant_newsletter_settings` (
  `tenant_id` int(10) unsigned NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` longtext NOT NULL,
  PRIMARY KEY (`tenant_id`,`setting_key`),
  CONSTRAINT `fk_newsletter_setting_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
