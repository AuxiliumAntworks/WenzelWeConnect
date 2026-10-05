-- Additive and repeatable. No historical numbers or live counters are changed.
CREATE TABLE IF NOT EXISTS tenant_offer_numbering_defaults (
 tenant_id INT UNSIGNED NOT NULL PRIMARY KEY,
 values_json LONGTEXT NOT NULL CHECK(JSON_VALID(values_json)),
 revision BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO tenant_offer_numbering_defaults(tenant_id,values_json)
SELECT id,JSON_OBJECT(
 'default_validity_days',COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='default_validity_days' AND is_active=1),'14'),
 'default_currency',COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='default_currency' AND is_active=1),'EUR'),
 'default_wenzel_contact_id',COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='default_wenzel_contact_id' AND is_active=1),'0'))
FROM app_tenants WHERE code='wenzel';

-- Bind the evidenced Wenzel compatibility record once; subsequent tenant renames are safe.
INSERT IGNORE INTO tenant_company_identity_assignments(company_id,tenant_id)
SELECT c.id,t.id FROM offer_companies c JOIN app_tenants t ON t.code='wenzel' AND c.name=t.name WHERE c.is_default=1;

-- User decision 05.10.2026: WeCo remains historical, never selectable for new offers.
-- Existing offers keep their foreign keys and inactive companies remain readable.
UPDATE offer_companies SET is_active=0 WHERE LOWER(TRIM(name)) IN ('weco','weco gmbh') AND is_active<>0;
