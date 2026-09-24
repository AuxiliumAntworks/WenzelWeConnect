-- Corporate identity assignment overrides legacy shared-resource candidates in company administration.
-- Commercial resources and historical offers are deliberately not reassigned.
CREATE TABLE IF NOT EXISTS tenant_company_identity_assignments (
 company_id INT UNSIGNED PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 FOREIGN KEY(company_id) REFERENCES offer_companies(id) ON DELETE RESTRICT,
 FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
INSERT IGNORE INTO tenant_company_identity_assignments(company_id,tenant_id)
SELECT c.id,t.id FROM offer_companies c JOIN app_tenants t ON t.code='wecombi'
WHERE LOWER(TRIM(c.name)) IN ('wecombi','wecombi gmbh');

-- Retain existing target edits; transfer the full saved signature before removing Wenzel's copy.
INSERT IGNORE INTO tenant_company_signatures(tenant_id,company_id,values_json)
SELECT a.tenant_id,s.company_id,s.values_json
FROM tenant_company_signatures s
JOIN app_tenants w ON w.id=s.tenant_id AND w.code='wenzel'
JOIN tenant_company_identity_assignments a ON a.company_id=s.company_id
JOIN app_tenants target ON target.id=a.tenant_id AND target.code='wecombi';

-- A fresh contact profile receives only unambiguous WeCombi fields, never Wenzel's identity.
INSERT IGNORE INTO tenant_company_contacts(tenant_id,central_json,branches_json,pdf_title,page_break_mode,revision)
SELECT a.tenant_id,JSON_OBJECT('company_name',c.name,
 'phone',COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.values_json,'$.phone')),''),
 'website',COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.values_json,'$.website_url')),''),
 'uid',COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.values_json,'$.uid')),''),
 'company_register',COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.values_json,'$.company_register')),''),
 'court',COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.values_json,'$.court')),''),
 'legal_notes',COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.values_json,'$.legal_notes')),''),
 'certifications',COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.values_json,'$.certifications')),'')),
 '[]','Firmenkontakt','none',1
FROM tenant_company_identity_assignments a
JOIN app_tenants t ON t.id=a.tenant_id AND t.code='wecombi'
JOIN offer_companies c ON c.id=a.company_id
JOIN tenant_company_signatures s ON s.tenant_id=a.tenant_id AND s.company_id=a.company_id
ORDER BY c.id;

-- Invalidate open Wenzel forms only when a signature is actually being removed.
UPDATE tenant_company_contacts p JOIN app_tenants w ON w.id=p.tenant_id AND w.code='wenzel'
SET p.revision=p.revision+1
WHERE EXISTS(SELECT 1 FROM tenant_company_signatures s
 JOIN tenant_company_identity_assignments a ON a.company_id=s.company_id
 JOIN app_tenants t ON t.id=a.tenant_id AND t.code='wecombi'
 WHERE s.tenant_id=w.id);
DELETE s FROM tenant_company_signatures s
JOIN app_tenants w ON w.id=s.tenant_id AND w.code='wenzel'
JOIN tenant_company_identity_assignments a ON a.company_id=s.company_id
JOIN app_tenants t ON t.id=a.tenant_id AND t.code='wecombi';
