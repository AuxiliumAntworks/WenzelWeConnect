-- 518_translogica_sync_preview.sql
-- Nutzerauftrag 18.11.2026: Prüfansicht „Translogica-Abgleich“ in den Einstellungen (nur aktive Sysadmins).
-- Ein Testlauf liest Translogica (TL_WEU) nur lesend, vergleicht je Mandant mit WeConnect und speichert das
-- Ergebnis zur Anzeige. Er schreibt nichts in Kunden, Adressen, Ansprechpartner oder Zahlungsbedingungen.
-- Neu:
--   translogica_company_tenants  Zuordnung Translogica-Firma (CfgCompanyID) → WeConnect-Mandant (app_tenants.id)
--   translogica_sync_runs        Testläufe (Warteschlange queued/running/completed/failed, Zusammenfassung)
--   translogica_sync_run_rows    Ergebniszeilen je Mandant und TL-Kundennummer
-- Startwerte: die drei Firmenzuordnungen laut Nutzerentscheidung 17.11.2026 (WENZEL→1, Global Mind→2, WECOMBI→3).
-- Auswirkung auf Bestandsdaten: keine. Additiv und wiederholbar (IF NOT EXISTS, INSERT IGNORE).
CREATE TABLE IF NOT EXISTS translogica_company_tenants (
    cfg_company_id CHAR(36) NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    title VARCHAR(190) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (cfg_company_id),
    UNIQUE KEY uq_translogica_company_tenant (tenant_id),
    CONSTRAINT fk_translogica_company_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO translogica_company_tenants (cfg_company_id, tenant_id, title)
SELECT '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96', id, 'WENZEL logistics GmbH' FROM app_tenants WHERE id = 1 AND code = 'wenzel';
INSERT IGNORE INTO translogica_company_tenants (cfg_company_id, tenant_id, title)
SELECT '392E806A-FD8A-41DE-A6BE-3809A3CE3055', id, 'Global Mind logistics GmbH' FROM app_tenants WHERE id = 2 AND code = 'globalmind';
INSERT IGNORE INTO translogica_company_tenants (cfg_company_id, tenant_id, title)
SELECT 'CBE1CBF6-9454-4C05-8BC4-77E5180850BC', id, 'WECOMBI Intermodal GmbH' FROM app_tenants WHERE id = 3 AND code = 'wecombi';

CREATE TABLE IF NOT EXISTS translogica_sync_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind VARCHAR(20) NOT NULL DEFAULT 'preview',
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    requested_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    heartbeat_at DATETIME NULL,
    message VARCHAR(500) NULL,
    error_text TEXT NULL,
    summary_json LONGTEXT NULL,
    PRIMARY KEY (id),
    KEY idx_translogica_sync_runs_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translogica_sync_run_rows (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    run_id BIGINT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    tl_customer_no VARCHAR(40) NOT NULL,
    category VARCHAR(20) NOT NULL,
    match_type VARCHAR(20) NOT NULL,
    customer_id INT UNSIGNED NULL,
    sort_name VARCHAR(190) NOT NULL,
    search_text VARCHAR(1000) NOT NULL,
    payload_json LONGTEXT NOT NULL,
    PRIMARY KEY (id),
    KEY idx_translogica_sync_rows_list (run_id, tenant_id, category, sort_name),
    KEY idx_translogica_sync_rows_name (run_id, tenant_id, sort_name),
    CONSTRAINT fk_translogica_sync_rows_run FOREIGN KEY (run_id) REFERENCES translogica_sync_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
