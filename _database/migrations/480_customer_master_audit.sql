-- Protokoll gemeinsamer Kundenstammdaten mit Mandant, Benutzer und Vorher-/Nachher-Werten (Paket B-I, Schritt 5)
-- sowie Herkunftsmandant neuer Kunden-Ansprechpartner (Anforderung A18). Additiv, wiederholbar.
SET @wc_master_audit_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
CREATE TABLE IF NOT EXISTS customer_master_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    entity VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tenant_id INT UNSIGNED NULL,
    actor_id INT UNSIGNED NULL,
    before_json LONGTEXT NULL,
    after_json LONGTEXT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY idx_customer_master_audit_customer (customer_id,id),
    KEY idx_customer_master_audit_entity (entity,entity_id,id),
    CONSTRAINT chk_customer_master_audit_entity CHECK (entity IN ('customer','contact','address')),
    CONSTRAINT chk_customer_master_audit_action CHECK (action IN ('create','update','delete'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE customer_contacts ADD COLUMN IF NOT EXISTS created_tenant_id INT UNSIGNED NULL, ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout=@wc_master_audit_lock_wait;
