-- Additive Fachbereichsfreigaben je Mandant; übernimmt nur den bestehenden Ausschreibungsstand, aktiviert nichts Neues.
SET @wc_area_release_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

CREATE TABLE IF NOT EXISTS tenant_area_releases (
    tenant_id INT UNSIGNED NOT NULL,
    area VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_released TINYINT UNSIGNED NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME(6) NULL,
    PRIMARY KEY (tenant_id,area),
    CONSTRAINT chk_tenant_area_release_area CHECK (area IN ('customers','offers','tenders')),
    CONSTRAINT chk_tenant_area_release_flag CHECK (is_released IN (0,1)),
    CONSTRAINT fk_tenant_area_release_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_area_release_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_area_release_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    area VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reason VARCHAR(255) NOT NULL,
    before_json LONGTEXT NULL,
    after_json LONGTEXT NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY idx_tenant_area_release_audit (tenant_id,id),
    CONSTRAINT chk_tenant_area_audit_area CHECK (area IN ('workspace','customers','offers','tenders')),
    CONSTRAINT chk_tenant_area_audit_action CHECK (action IN ('release','block','migration')),
    CONSTRAINT chk_tenant_area_audit_actor CHECK (actor_id IS NOT NULL OR action='migration'),
    CONSTRAINT fk_tenant_area_audit_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_area_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bestehender Betrieb: Mandanten mit freigegebenem Arbeitsbereich und aktivem Ausschreibungs-Scope
-- arbeiten heute bereits im Mandanten-Ausschreibungsweg. Nur diesen Stand übernehmen; wiederholbar.
INSERT INTO tenant_area_release_audit (tenant_id,area,actor_id,action,reason,before_json,after_json)
SELECT t.id,'tenders',NULL,'migration','Übernahme des bestehenden Ausschreibungsbetriebs (Migration 477)',NULL,JSON_OBJECT('is_released',1)
FROM app_tenants t
JOIN tenant_workspace_releases w ON w.tenant_id=t.id AND w.is_ready=1
JOIN tenant_permission_scopes s ON s.tenant_id=t.id AND s.scope_code='tenders' AND s.is_enabled=1
WHERE t.access_enabled=1
  AND NOT EXISTS (SELECT 1 FROM tenant_area_releases r WHERE r.tenant_id=t.id AND r.area='tenders');

INSERT IGNORE INTO tenant_area_releases (tenant_id,area,is_released,revision)
SELECT t.id,'tenders',1,0
FROM app_tenants t
JOIN tenant_workspace_releases w ON w.tenant_id=t.id AND w.is_ready=1
JOIN tenant_permission_scopes s ON s.tenant_id=t.id AND s.scope_code='tenders' AND s.is_enabled=1
WHERE t.access_enabled=1;

SET SESSION lock_wait_timeout=@wc_area_release_lock_wait;
