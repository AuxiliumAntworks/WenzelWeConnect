-- Produktionsstrukturen (Stand 25.11.2026, SHOW CREATE TABLE lesend) für Migrationen 545/546; Fremdschlüssel
-- auf nicht benötigte Tabellen entfernt, leads/app_tenants/tenant_roles auf die verwendeten Spalten reduziert.
CREATE TABLE app_tenants (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, code VARCHAR(32) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE leads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NULL DEFAULT NULL,
  responsible_user_id INT UNSIGNED NOT NULL DEFAULT 1,
  outlook_calendar_id VARCHAR(255) COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
  outlook_event_id VARCHAR(255) COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
  outlook_binding_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE tenant_roles (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant_id INT UNSIGNED NOT NULL, code VARCHAR(100) NOT NULL, KEY (tenant_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE tenant_permission_scopes (
  tenant_id INT UNSIGNED NOT NULL,
  scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (tenant_id,scope_code),
  CONSTRAINT fk_tenant_scope_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id),
  CONSTRAINT chk_tenant_scope_enabled CHECK (is_enabled IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE tenant_role_permissions (
  tenant_id INT UNSIGNED NOT NULL,
  role_id INT UNSIGNED NOT NULL,
  scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  access_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (tenant_id,role_id,scope_code),
  KEY fk_tenant_permission_scope (tenant_id,scope_code),
  CONSTRAINT fk_tenant_permission_role FOREIGN KEY (tenant_id, role_id) REFERENCES tenant_roles (tenant_id, id),
  CONSTRAINT fk_tenant_permission_scope FOREIGN KEY (tenant_id, scope_code) REFERENCES tenant_permission_scopes (tenant_id, scope_code),
  CONSTRAINT chk_tenant_role_level CHECK (access_level BETWEEN 0 AND 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE tenant_lead_microsoft_bindings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  binding_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  tenant_id int(10) unsigned NOT NULL,
  user_id int(10) unsigned NOT NULL,
  connection_id bigint(20) unsigned NOT NULL,
  provider_tenant_id varchar(100) NOT NULL,
  provider_user_id varchar(190) NOT NULL,
  source_kind varchar(20) NOT NULL,
  source_id varchar(1024) NOT NULL,
  source_name varchar(255) NOT NULL,
  source_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  mailbox_id bigint(20) unsigned DEFAULT NULL,
  is_enabled tinyint(1) NOT NULL DEFAULT 1,
  created_by int(10) unsigned NOT NULL,
  created_at datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (id),
  UNIQUE KEY uq_lead_microsoft_binding (binding_hash),
  KEY idx_lead_microsoft_binding_user (user_id,tenant_id,source_kind,is_enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE lead_follow_up_outlook_events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  lead_id bigint(20) unsigned NOT NULL,
  source_type varchar(20) NOT NULL,
  source_id bigint(20) unsigned NOT NULL,
  responsible_user_id bigint(20) unsigned NOT NULL,
  follow_up_at datetime NOT NULL,
  calendar_id varchar(255) DEFAULT NULL,
  outlook_event_id varchar(255) DEFAULT NULL,
  outlook_event_modified_at datetime DEFAULT NULL,
  sync_status varchar(30) NOT NULL DEFAULT 'not_synced',
  sync_error text DEFAULT NULL,
  last_synced_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  binding_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lead_follow_up_source (source_type,source_id),
  KEY idx_lead_follow_up_lead (lead_id),
  KEY idx_lead_follow_up_user (responsible_user_id,follow_up_at),
  KEY idx_lead_follow_up_outlook (calendar_id,outlook_event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE lead_outlook_inbox (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  calendar_id varchar(255) NOT NULL,
  outlook_event_id varchar(255) NOT NULL,
  subject varchar(255) NOT NULL,
  body_preview text DEFAULT NULL,
  start_at datetime DEFAULT NULL,
  end_at datetime DEFAULT NULL,
  outlook_modified_at datetime DEFAULT NULL,
  status varchar(30) NOT NULL DEFAULT 'pending',
  converted_lead_id bigint(20) unsigned DEFAULT NULL,
  ignored_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  binding_id bigint(20) unsigned NOT NULL DEFAULT 0,
  tenant_id int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lead_outlook_inbox_binding_event (user_id,binding_id,calendar_id,outlook_event_id),
  KEY idx_lead_outlook_inbox_status (status,start_at),
  KEY idx_lead_outlook_inbox_converted (converted_lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE lead_calendar_sync_states (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  calendar_id varchar(255) NOT NULL,
  delta_link mediumtext DEFAULT NULL,
  window_start datetime DEFAULT NULL,
  window_end datetime DEFAULT NULL,
  last_delta_at datetime DEFAULT NULL,
  last_full_at datetime DEFAULT NULL,
  last_status varchar(30) DEFAULT NULL,
  last_error text DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  binding_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lead_calendar_sync_state_binding (user_id,binding_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE lead_calendar_subscriptions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  subscription_id varchar(255) DEFAULT NULL,
  calendar_id varchar(255) NOT NULL,
  client_state varchar(255) NOT NULL,
  expiration_at datetime DEFAULT NULL,
  status varchar(30) NOT NULL DEFAULT 'pending',
  last_notification_at datetime DEFAULT NULL,
  last_renewed_at datetime DEFAULT NULL,
  last_error text DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  binding_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lead_calendar_subscription_binding (user_id,binding_id),
  KEY idx_lead_calendar_subscription_id (subscription_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE lead_email_imports (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  lead_id bigint(20) unsigned NOT NULL,
  user_id int(10) unsigned DEFAULT NULL,
  source_connection_id bigint(20) unsigned DEFAULT NULL,
  source_mailbox_id bigint(20) unsigned DEFAULT NULL,
  graph_message_id varchar(255) NOT NULL,
  imported_at datetime NOT NULL,
  source_binding_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lead_email_imports_source_graph (lead_id,source_binding_id,graph_message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
