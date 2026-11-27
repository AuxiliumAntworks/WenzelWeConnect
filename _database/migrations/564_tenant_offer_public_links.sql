-- 564_tenant_offer_public_links.sql
-- (umbenannt von 563 am 27.11.2026: Nummer parallel vergeben, nicht ausgeführt)
-- Nutzerentscheidung W10 (26.11.2026, Wenzel-Umschaltung Angebote): Die bestehenden unbefristeten Portal-Links des
-- Bestandsmandanten (offers.public_access_token) werden im Mandantenweg über eine Bindung aufgelöst
-- (TenantPublicOfferAccess). Die Tabelle gab es bisher nur im lokalen Testschema (Konzept C-II-a V4).
-- Zweck: Tabelle anlegen und jeden heute aktiven Token (48 Hex-Zeichen) des Bestandsmandanten an sein Angebot binden.
-- Auswirkung auf Bestandsdaten: keine Änderung an Angeboten oder Tokens; nur neue Bindungszeilen (live 26.11.2026:
-- 1.059 aktive, eindeutige Tokens). Nach dieser Migration entstandene Links bindet die Freigabe-Aktion der Angebote.
-- Wiederholbar.
CREATE TABLE IF NOT EXISTS tenant_offer_public_links (
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK(is_enabled IN(0,1)),
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CONSTRAINT fk_tenant_offer_public_link_offer FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 INDEX idx_tenant_offer_public_link_offer(tenant_id,offer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tenant_offer_public_links(token_hash,tenant_id,offer_id,is_enabled)
SELECT SHA2(o.public_access_token,256),o.tenant_id,o.id,1
FROM offers o JOIN tenant_operation_primary p ON p.id=1 AND o.tenant_id=p.tenant_id
WHERE o.public_access_enabled=1 AND o.public_access_token REGEXP '^[a-f0-9]{48}$';
