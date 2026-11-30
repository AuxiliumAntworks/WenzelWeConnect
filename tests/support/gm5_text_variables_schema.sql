CREATE TABLE `global_text_variables` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `variable_key` varchar(120) NOT NULL,
  `label` varchar(180) NOT NULL,
  `variable_value` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 100,
  `created_by` int(10) unsigned DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `variable_key` (`variable_key`),
  KEY `idx_global_text_variables_active` (`is_active`),
  KEY `idx_global_text_variables_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tenant_operation_primary` (
  `id` tinyint(3) unsigned NOT NULL CHECK (`id` = 1),
  `tenant_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tenant_id` (`tenant_id`),
  CONSTRAINT `tenant_operation_primary_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE `app_tenants` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(190) NOT NULL,
  `access_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `revision` int(10) unsigned NOT NULL DEFAULT 0,
  `entry_domain` varchar(253) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_app_tenants_code` (`code`),
  KEY `idx_app_tenants_entry_domain` (`entry_domain`),
  CONSTRAINT `chk_app_tenants_enabled` CHECK (`access_enabled` in (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

