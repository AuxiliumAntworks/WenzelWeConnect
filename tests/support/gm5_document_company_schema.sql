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
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tenant_operation_primary` (
  `id` tinyint(3) unsigned NOT NULL CHECK (`id` = 1),
  `tenant_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tenant_id` (`tenant_id`),
  CONSTRAINT `tenant_operation_primary_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `tenant_company_identity_assignments` (
  `company_id` int(10) unsigned NOT NULL,
  `tenant_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`company_id`),
  KEY `tenant_id` (`tenant_id`),
  CONSTRAINT `tenant_company_identity_assignments_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `offer_companies` (`id`),
  CONSTRAINT `tenant_company_identity_assignments_ibfk_2` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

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
) ENGINE=InnoDB AUTO_INCREMENT=526229 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

