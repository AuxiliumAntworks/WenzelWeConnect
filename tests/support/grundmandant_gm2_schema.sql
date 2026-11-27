-- Schema-only fixture (SHOW CREATE TABLE, production, read-only 26.11.2026) for tenant_base_start_values_mariadb_test.php.
-- Contains no data and no secrets. Used only against isolated synthetic test databases.
DROP TABLE IF EXISTS `offer_templates`;
CREATE TABLE `offer_templates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `template_type` enum('standard','project','framework','service') NOT NULL DEFAULT 'standard',
  `intro_text` mediumtext DEFAULT NULL,
  `footer_text` mediumtext DEFAULT NULL,
  `terms_text` mediumtext DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(10) unsigned DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `pdf_layout_key` varchar(20) DEFAULT NULL,
  `pdf_cover_intro_mode` varchar(20) DEFAULT NULL,
  `pdf_cover_layout_json` longtext DEFAULT NULL,
  `pdf_intro_layout_json` longtext DEFAULT NULL,
  `pdf_company_section_enabled` tinyint(4) DEFAULT NULL,
  `pdf_contact_blocks_mode` varchar(10) DEFAULT NULL,
  `pdf_sales_order_mail_default` tinyint(1) DEFAULT NULL,
  `pdf_sales_order_mail_position` varchar(10) DEFAULT NULL,
  `pdf_contact_defaults_json` longtext DEFAULT NULL,
  `pdf_intro_content` mediumtext DEFAULT NULL,
  `pdf_interleaf_title_size_pt` decimal(4,1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_offer_templates_active` (`is_active`),
  KEY `idx_offer_templates_type` (`template_type`),
  KEY `idx_offer_pdf_layout_key` (`pdf_layout_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `offer_text_templates`;
CREATE TABLE `offer_text_templates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `block_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(180) NOT NULL,
  `freight_type` varchar(40) NOT NULL DEFAULT 'general',
  `content` mediumtext NOT NULL,
  `text_align` enum('left','justify','center','right') NOT NULL DEFAULT 'left',
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 100,
  `created_by` int(10) unsigned DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_offer_text_templates_block` (`block_id`),
  KEY `idx_offer_text_templates_freight` (`freight_type`),
  KEY `idx_offer_text_templates_active` (`is_active`),
  CONSTRAINT `fk_offer_text_templates_block` FOREIGN KEY (`block_id`) REFERENCES `offer_blocks` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `tenant_offer_resources`;
CREATE TABLE `tenant_offer_resources` (
  `resource_kind` varchar(40) NOT NULL,
  `resource_id` bigint(20) unsigned NOT NULL,
  `owner_tenant_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`resource_kind`,`resource_id`),
  KEY `fk_offer_resource_owner` (`owner_tenant_id`),
  CONSTRAINT `fk_offer_resource_owner` FOREIGN KEY (`owner_tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `tenant_offer_resource_grants`;
CREATE TABLE `tenant_offer_resource_grants` (
  `resource_kind` varchar(40) NOT NULL,
  `resource_id` bigint(20) unsigned NOT NULL,
  `tenant_id` int(10) unsigned NOT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`resource_kind`,`resource_id`,`tenant_id`),
  KEY `fk_offer_resource_grant_tenant` (`tenant_id`),
  KEY `fk_offer_resource_grant_actor` (`created_by`),
  CONSTRAINT `fk_offer_resource_grant_actor` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_offer_resource_grant_resource` FOREIGN KEY (`resource_kind`, `resource_id`) REFERENCES `tenant_offer_resources` (`resource_kind`, `resource_id`),
  CONSTRAINT `fk_offer_resource_grant_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `tenant_start_value_copies`;
CREATE TABLE `tenant_start_value_copies` (
  `tenant_id` int(10) unsigned NOT NULL,
  `kind` varchar(32) NOT NULL,
  `source_id` bigint(20) unsigned NOT NULL,
  `target_id` bigint(20) unsigned NOT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`tenant_id`,`kind`,`source_id`),
  UNIQUE KEY `uniq_start_value_target` (`kind`,`target_id`),
  CONSTRAINT `tenant_start_value_copies_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`),
  CONSTRAINT `chk_start_value_kind` CHECK (`kind` in ('template','text_template'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `tenant_warehouse_catalogs`;
CREATE TABLE `tenant_warehouse_catalogs` (
  `tenant_id` int(10) unsigned NOT NULL,
  `values_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`values_json`)),
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`tenant_id`),
  CONSTRAINT `tenant_warehouse_catalogs_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `tenant_warehouse_catalog_audit`;
CREATE TABLE `tenant_warehouse_catalog_audit` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` int(10) unsigned NOT NULL,
  `actor_id` int(10) unsigned NOT NULL,
  `before_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`before_values`)),
  `after_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`after_values`)),
  `occurred_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `idx_tenant_warehouse_catalog_audit` (`tenant_id`,`id`),
  KEY `actor_id` (`actor_id`),
  CONSTRAINT `tenant_warehouse_catalog_audit_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`),
  CONSTRAINT `tenant_warehouse_catalog_audit_ibfk_2` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `tenant_cooperation_intro_settings`;
CREATE TABLE `tenant_cooperation_intro_settings` (
  `tenant_id` int(10) unsigned NOT NULL,
  `template_text` mediumtext NOT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_by` int(10) unsigned NOT NULL,
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`tenant_id`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `tenant_cooperation_intro_settings_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`),
  CONSTRAINT `tenant_cooperation_intro_settings_ibfk_2` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `tenant_cooperation_intro_audit`;
CREATE TABLE `tenant_cooperation_intro_audit` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` int(10) unsigned NOT NULL,
  `actor_id` int(10) unsigned NOT NULL,
  `before_template` mediumtext DEFAULT NULL,
  `after_template` mediumtext NOT NULL,
  `reason` varchar(100) NOT NULL,
  `occurred_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `tenant_id` (`tenant_id`,`id`),
  KEY `actor_id` (`actor_id`),
  CONSTRAINT `tenant_cooperation_intro_audit_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`),
  CONSTRAINT `tenant_cooperation_intro_audit_ibfk_2` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `tenant_design_parameter_profiles`;
CREATE TABLE `tenant_design_parameter_profiles` (
  `scope_id` int(10) unsigned NOT NULL,
  `values_json` longtext NOT NULL,
  `revision` bigint(20) unsigned NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`scope_id`),
  CONSTRAINT `chk_design_parameter_json` CHECK (json_valid(`values_json`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `tenant_design_parameter_history`;
CREATE TABLE `tenant_design_parameter_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `scope_id` int(10) unsigned NOT NULL,
  `actor_id` int(10) unsigned NOT NULL,
  `before_values` longtext NOT NULL,
  `after_values` longtext NOT NULL,
  `reason` varchar(190) NOT NULL,
  `occurred_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `scope_history` (`scope_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `tenant_mail_templates`;
CREATE TABLE `tenant_mail_templates` (
  `tenant_id` bigint(20) unsigned NOT NULL,
  `values_json` longtext NOT NULL,
  `revision` bigint(20) unsigned NOT NULL DEFAULT 1,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`tenant_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (json_valid(`values_json`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `tenant_setup_templates`;
CREATE TABLE `tenant_setup_templates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(64) NOT NULL,
  `name` varchar(190) NOT NULL,
  `source_code` varchar(32) NOT NULL,
  `schema_version` int(10) unsigned NOT NULL DEFAULT 1,
  `values_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`values_json`)),
  `captured_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
DROP TABLE IF EXISTS `offer_template_letterheads`;
CREATE TABLE `offer_template_letterheads` (
  `tenant_id` int(10) unsigned NOT NULL,
  `template_id` int(10) unsigned NOT NULL,
  `pdf_bytes` longblob DEFAULT NULL,
  `first_pdf_bytes` longblob DEFAULT NULL,
  `following_pdf_bytes` longblob DEFAULT NULL,
  `first_filename` varchar(255) DEFAULT NULL,
  `following_filename` varchar(255) DEFAULT NULL,
  `sha256` char(64) DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_by` int(10) unsigned NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`tenant_id`,`template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `tenant_operation_primary`;
CREATE TABLE `tenant_operation_primary` (
  `id` tinyint(3) unsigned NOT NULL CHECK (`id` = 1),
  `tenant_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tenant_id` (`tenant_id`),
  CONSTRAINT `tenant_operation_primary_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
DROP TABLE IF EXISTS `tenant_area_release_audit`;
CREATE TABLE `tenant_area_release_audit` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` int(10) unsigned NOT NULL,
  `area` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` varchar(255) NOT NULL,
  `before_json` longtext DEFAULT NULL,
  `after_json` longtext NOT NULL,
  `occurred_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `idx_tenant_area_release_audit` (`tenant_id`,`id`),
  KEY `fk_tenant_area_audit_actor` (`actor_id`),
  CONSTRAINT `fk_tenant_area_audit_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_tenant_area_audit_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `app_tenants` (`id`),
  CONSTRAINT `chk_tenant_area_audit_actor` CHECK (`actor_id` is not null or `action` = 'migration'),
  CONSTRAINT `chk_tenant_area_audit_action` CHECK (`action` in ('release','block','migration','setup','adopt','start')),
  CONSTRAINT `chk_tenant_area_audit_area` CHECK (`area` in ('workspace','customers','offers','tenders','revenue','leads','setup','startvalues'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
