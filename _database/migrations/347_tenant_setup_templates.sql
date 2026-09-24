-- Immutable setup snapshots; no operative tenant, credentials or permissions.
CREATE TABLE IF NOT EXISTS tenant_setup_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(190) NOT NULL,
    source_code VARCHAR(32) NOT NULL,
    schema_version INT UNSIGNED NOT NULL DEFAULT 1,
    values_json JSON NOT NULL,
    captured_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS tenant_setup_template_applications (
    tenant_id INT UNSIGNED PRIMARY KEY,
    template_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    snapshot_hash CHAR(64) NOT NULL,
    applied_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    FOREIGN KEY (template_id) REFERENCES tenant_setup_templates(id) ON DELETE RESTRICT,
    FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Capture the effective Wenzel configuration at deployment time, once only.
-- Explicit keys intentionally exclude mail, integrations, counters and access data.
INSERT INTO tenant_setup_templates(code,name,source_code,values_json)
SELECT 'wenzel-initial','Wenzel – Grundkonfiguration','wenzel',
    JSON_OBJECT(
        'customer_defaults', JSON_OBJECT(
            'customer_default_payment_terms_days', COALESCE(d.payment_terms_days,30),
            'customer_default_invoice_cycle_days', COALESCE(d.invoice_cycle_days,30)),
        'design', JSON_EXTRACT(JSON_MERGE_PATCH(b.values_json,COALESCE(p.values_json,'{}')),'$'),
        'menu', JSON_EXTRACT(COALESCE(m.values_json,'{}'),'$'))
FROM app_tenants t
JOIN tenant_design_profiles b ON b.scope_id=0
LEFT JOIN tenant_design_profiles p ON p.tenant_id=t.id
LEFT JOIN tenant_customer_defaults d ON d.tenant_id=t.id
LEFT JOIN tenant_menu_profiles m ON m.tenant_id=t.id
WHERE t.code='wenzel'
AND NOT EXISTS (SELECT 1 FROM tenant_setup_templates WHERE code='wenzel-initial');
