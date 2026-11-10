-- Nutzerauftrag 09.11.2026: Mandantenbezogenen Angebots-Papierkorb aktivieren (TENANT_OFFER_TRASH=1).
-- Zweck: Schema für App\Tenancy\TenantOfferTrash, das bisher nur als lokales Testskript
-- (tools/local-test/tenant-offer-trash.sql) bestand: Versionszähler je Angebot gegen parallele
-- Papierkorbaktionen und Protokoll der Mandanten-Papierkorbaktionen (verschieben/wiederherstellen).
-- Auswirkung auf Bestandsdaten: keine. Neue Spalte offers.tenant_trash_revision mit Startwert 0 für alle
-- Angebote, neue leere Tabelle tenant_offer_trash_audit. Keine Angebote werden aus- oder eingeblendet.
-- Wiederholbar: ADD COLUMN IF NOT EXISTS / CREATE TABLE IF NOT EXISTS.
-- Fremdschlüssel (tenant_id, offer_id) nutzt den vorhandenen eindeutigen Index uq_offers_tenant_identity.

ALTER TABLE offers ADD COLUMN IF NOT EXISTS tenant_trash_revision INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS tenant_offer_trash_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    offer_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    action ENUM('hide','restore') NOT NULL,
    reason VARCHAR(250) NOT NULL,
    revision INT UNSIGNED NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY idx_tenant_offer_trash_audit_offer (tenant_id, offer_id, id),
    KEY idx_tenant_offer_trash_audit_actor (actor_id),
    CONSTRAINT fk_tenant_offer_trash_audit_offer FOREIGN KEY (tenant_id, offer_id) REFERENCES offers (tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_offer_trash_audit_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
