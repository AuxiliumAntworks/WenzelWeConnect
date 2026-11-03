-- Zusätzliche Domainzuordnungen je Mandant als Daten; ersetzt die bisher im Code festgelegten Zuordnungen
-- mit unverändertem Verhalten. app_tenants.entry_domain bleibt die kanonische Domain für erzeugte Links.
SET @wc_tenant_domain_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

CREATE TABLE IF NOT EXISTS tenant_domains (
    domain VARCHAR(253) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    -- Exklusiv: nur dieser Mandant erscheint auf der Domain (Auswahl entfällt).
    is_exclusive TINYINT UNSIGNED NOT NULL DEFAULT 0,
    -- Domain liefert 503, solange der Arbeitsbereich des Mandanten nicht freigeschaltet ist.
    requires_workspace TINYINT UNSIGNED NOT NULL DEFAULT 0,
    -- Anmeldeseiten verwenden das Design dieses Mandanten.
    login_branding TINYINT UNSIGNED NOT NULL DEFAULT 0,
    exclusive_domain VARCHAR(253) CHARACTER SET ascii COLLATE ascii_general_ci AS (IF(is_exclusive=1,domain,NULL)) PERSISTENT,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (domain,tenant_id),
    UNIQUE KEY uq_tenant_domain_exclusive (exclusive_domain),
    KEY idx_tenant_domain_tenant (tenant_id),
    CONSTRAINT chk_tenant_domain_flags CHECK (is_exclusive IN (0,1) AND requires_workspace IN (0,1) AND login_branding IN (0,1)),
    CONSTRAINT chk_tenant_domain_exclusive_flags CHECK (is_exclusive=1 OR (requires_workspace=0 AND login_branding=0)),
    CONSTRAINT fk_tenant_domain_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bisherige feste Zuordnungen aus TenantDomain::DEDICATED_TENANTS, Sperre (enforceSetupLock) und LoginBranding.
INSERT IGNORE INTO tenant_domains (domain,tenant_id,is_exclusive,requires_workspace,login_branding)
SELECT 'wemail.wenzel-logistics.com',id,1,0,0 FROM app_tenants WHERE code='wenzel';
INSERT IGNORE INTO tenant_domains (domain,tenant_id,is_exclusive,requires_workspace,login_branding)
SELECT 'wemail.global-mind.at',id,1,0,1 FROM app_tenants WHERE code='globalmind';
INSERT IGNORE INTO tenant_domains (domain,tenant_id,is_exclusive,requires_workspace,login_branding)
SELECT 'weconnect.global-mind.at',id,1,1,0 FROM app_tenants WHERE code='globalmind';

SET SESSION lock_wait_timeout=@wc_tenant_domain_lock_wait;
