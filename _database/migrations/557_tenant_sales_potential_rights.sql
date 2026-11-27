-- 557_tenant_sales_potential_rights.sql
-- Nutzerentscheidung A2 (26.11.2026, Paket B-II-b Kundenansichten, Teilpaket 1 Angebote): Umsatzpotenzial der Angebote
-- im Mandantenweg über zwei eigene Mandanten-Aktionsrechte („Umsatzpotenzial ansehen“, „Umsatzpotenzial bearbeiten“),
-- getrennt vom bestätigten 39-Aktionen-Rollenstandard. Startwert in allen Mandanten: Rollen „Administrator“ (admin) und
-- „Kundenbetreuer“ (sales_external).
-- Auswirkung auf Bestandsdaten: neue Protokolltabelle; Rollenrechte nur dort ergänzt, wo noch kein Wert besteht
-- (INSERT IGNORE). Keine bestehende Berechtigung und kein Angebotsinhalt wird verändert. Wiederholbar.
CREATE TABLE IF NOT EXISTS tenant_sales_potential_action_permission_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    subject_type ENUM('role','user') NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_decisions JSON NOT NULL,
    after_decisions JSON NOT NULL,
    occurred_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_sales_potential_action_audit_subject (tenant_id,subject_type,subject_id,id),
    CONSTRAINT fk_sales_potential_action_audit_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sales_potential_action_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tenant_role_action_permissions (tenant_id,role_id,scope_code,action_code,is_allowed)
SELECT r.tenant_id, r.id, 'offers', standard.action_code, 1
FROM tenant_roles r
JOIN (
    SELECT 'admin' AS role_code, 'action.offers.sales_potential.view' AS action_code
    UNION ALL SELECT 'admin', 'action.offers.sales_potential.edit'
    UNION ALL SELECT 'sales_external', 'action.offers.sales_potential.view'
    UNION ALL SELECT 'sales_external', 'action.offers.sales_potential.edit'
) standard ON standard.role_code = r.code
JOIN tenant_action_policies policy ON policy.tenant_id = r.tenant_id AND policy.scope_code = 'offers';
