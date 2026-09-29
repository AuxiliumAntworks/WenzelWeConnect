CREATE TABLE IF NOT EXISTS tenant_warehouse_catalogs (
    tenant_id INT UNSIGNED NOT NULL PRIMARY KEY,
    values_json JSON NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_warehouse_catalog_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_values JSON NULL,
    after_values JSON NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX idx_tenant_warehouse_catalog_audit (tenant_id,id),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing Lagerlogistik settings belong to Wenzel. Other tenants require an explicit setup.
INSERT IGNORE INTO tenant_warehouse_catalogs(tenant_id,values_json,revision)
SELECT t.id,JSON_OBJECT(
    'locations_json',COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='warehouse_logistics_locations_json' AND is_active=1 LIMIT 1),'[]'),
    'services_json',COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='warehouse_logistics_services_json' AND is_active=1 LIMIT 1),'[]'),
    'module_types_text',COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='warehouse_logistics_module_types_text' AND is_active=1 LIMIT 1),''),
    'unit_options_text',COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='warehouse_logistics_unit_options_text' AND is_active=1 LIMIT 1),''),
    'storage_types_text',COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='warehouse_logistics_storage_types_text' AND is_active=1 LIMIT 1),'')
),1 FROM app_tenants t WHERE t.code='wenzel';
