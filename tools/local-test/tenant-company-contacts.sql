-- Separate tenant-owned contact profiles; no inheritance from shared offer companies.
CREATE TABLE tenant_company_contacts (
    tenant_id INT UNSIGNED PRIMARY KEY,
    central_json JSON NOT NULL,
    branches_json JSON NOT NULL,
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
-- Preserve only explicitly stored legacy contact data, exclusively for Wenzel.
-- Missing profiles stay missing; no fabricated company/address defaults.
INSERT INTO tenant_company_contacts(tenant_id,central_json,branches_json)
SELECT t.id,c.setting_value,COALESCE(NULLIF(b.setting_value,''),'[]')
FROM app_tenants t
JOIN offer_settings c ON c.setting_key='wenzel_company_contact_central_json' AND c.is_active=1
LEFT JOIN offer_settings b ON b.setting_key='wenzel_company_contact_branches_json' AND b.is_active=1
WHERE t.code='wenzel' AND c.setting_value IS NOT NULL AND c.setting_value<>'';
