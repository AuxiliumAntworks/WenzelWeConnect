-- 529_translogica_contact_differences.sql
-- Nutzerauftrag 20.11.2026 (Translogica-Import, alle Mandanten): Abweichungen zwischen Translogica und einem vorhandenen
-- WeConnect-Ansprechpartner überschreibt der Import nicht. Er speichert sie je Ansprechpartner, Mandant und Feld als
-- Info-Feld. Angezeigt werden sie auf der Bearbeiten-Seite des Ansprechpartners mit „Übernehmen / Ablehnen“.
-- Status: open (offen), accepted (übernommen), rejected (abgelehnt; erscheint wieder, wenn sich der TL-Wert ändert),
-- resolved (Abweichung besteht nicht mehr).
-- Auswirkung auf Bestandsdaten: keine. Neue, leere Tabelle; additiv, wiederholbar.
SET @wc_tl_contact_diff_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

CREATE TABLE IF NOT EXISTS customer_contact_tl_differences (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    tl_customer_no VARCHAR(40) NOT NULL DEFAULT '',
    field VARCHAR(40) NOT NULL,
    wc_value VARCHAR(500) NULL,
    tl_value VARCHAR(500) NOT NULL,
    tl_text VARCHAR(500) NOT NULL DEFAULT '',
    status VARCHAR(16) NOT NULL DEFAULT 'open',
    run_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    decided_by INT UNSIGNED NULL,
    decided_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contact_tl_diff_field (contact_id, tenant_id, field),
    KEY idx_contact_tl_diff_customer_status (customer_id, status),
    CONSTRAINT fk_contact_tl_diff_contact FOREIGN KEY (contact_id) REFERENCES customer_contacts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET SESSION lock_wait_timeout=@wc_tl_contact_diff_lock_wait;
