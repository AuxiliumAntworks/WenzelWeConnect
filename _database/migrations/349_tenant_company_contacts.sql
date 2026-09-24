CREATE TABLE IF NOT EXISTS tenant_company_contacts (
 tenant_id INT UNSIGNED PRIMARY KEY,
 central_json JSON NOT NULL,
 branches_json JSON NOT NULL,
 FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
ALTER TABLE tenant_company_contacts ADD COLUMN IF NOT EXISTS revision INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE tenant_company_contacts ADD COLUMN IF NOT EXISTS pdf_title VARCHAR(190) NOT NULL DEFAULT 'Firmenkontakt';
ALTER TABLE tenant_company_contacts ADD COLUMN IF NOT EXISTS page_break_mode VARCHAR(20) NOT NULL DEFAULT 'none';
CREATE TABLE IF NOT EXISTS tenant_company_signatures (
 tenant_id INT UNSIGNED NOT NULL,
 company_id INT UNSIGNED NOT NULL,
 values_json JSON NOT NULL,
 PRIMARY KEY(tenant_id,company_id),
 FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 FOREIGN KEY(company_id) REFERENCES offer_companies(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS tenant_company_contact_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 before_values JSON NOT NULL,
 after_values JSON NOT NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 INDEX(tenant_id,id),
 FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
-- Existing pilot profiles and all later edits are preserved on repeated execution.
INSERT IGNORE INTO tenant_company_contacts(tenant_id,central_json,branches_json,pdf_title,page_break_mode)
SELECT t.id,
 COALESCE(NULLIF((SELECT setting_value FROM offer_settings WHERE setting_key='wenzel_company_contact_central_json' AND is_active=1),''),JSON_OBJECT('company_name',t.name)),
 COALESCE(NULLIF((SELECT setting_value FROM offer_settings WHERE setting_key='wenzel_company_contact_branches_json' AND is_active=1),''),'[]'),
 COALESCE(NULLIF((SELECT setting_value FROM offer_settings WHERE setting_key='wenzel_company_contact_pdf_title' AND is_active=1),''),'Firmenkontakt'),
 COALESCE(NULLIF((SELECT setting_value FROM offer_settings WHERE setting_key='wenzel_company_contact_page_break_mode' AND is_active=1),''),'none')
FROM app_tenants t WHERE t.code='wenzel';
INSERT IGNORE INTO tenant_company_signatures(tenant_id,company_id,values_json)
SELECT t.id,c.id,JSON_OBJECT(
 'website_url',COALESCE(c.signature_website_url,''),'logo_url',COALESCE(c.signature_logo_url,''),
 'address',COALESCE(NULLIF(c.signature_address,''),c.sender_address,''),'extra',COALESCE(c.signature_extra,''),
 'phone',COALESCE(c.signature_phone,''),'uid',COALESCE(c.signature_uid,''),
 'company_register',COALESCE(c.signature_company_register,''),'court',COALESCE(c.signature_court,''),
 'legal_notes',COALESCE(c.signature_legal_notes,''),'certifications',COALESCE(c.signature_certifications,''))
FROM app_tenants t CROSS JOIN offer_companies c WHERE t.code='wenzel';

-- Existing pilot rows receive the legacy PDF metadata once, without replacing contacts.
UPDATE tenant_company_contacts c JOIN app_tenants t ON t.id=c.tenant_id
SET c.pdf_title=COALESCE(NULLIF((SELECT setting_value FROM offer_settings WHERE setting_key='wenzel_company_contact_pdf_title' AND is_active=1),''),'Firmenkontakt'),
 c.page_break_mode=COALESCE(NULLIF((SELECT setting_value FROM offer_settings WHERE setting_key='wenzel_company_contact_page_break_mode' AND is_active=1),''),'none'),c.revision=1
WHERE t.code='wenzel' AND c.revision=0;
UPDATE tenant_company_contacts SET revision=1 WHERE revision=0;
