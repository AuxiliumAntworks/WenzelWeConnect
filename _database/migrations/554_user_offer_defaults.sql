-- 554_user_offer_defaults.sql
-- Nutzerauftrag 26.11.2026: Vorbelegung von Angebotseinstellungen je Benutzer und Mandant, gepflegt im eigenen
-- Profil (/system/profile). Je Mandant: eigener verknüpfter Ansprechpartner als Innendienst, Disponent und/oder
-- Kundenbetreuer sowie die angebotsweiten PDF-Schalter „Ansprechpartner im PDF“ und „Funktion im PDF“.
-- Wirkung ausschließlich bei der Neuanlage eines Angebots (auch Mail → Angebot) durch diesen Benutzer im Mandanten.
-- Ein Datensatz besteht nur, wenn der Benutzer „Vorbelegung für diesen Mandanten verwenden“ aktiviert hat;
-- ohne Datensatz bleibt das bisherige Verhalten.
-- Auswirkung auf Bestandsdaten: keine. Neue, leere Tabelle; bestehende Angebote, Benutzer und Einstellungen
-- bleiben unverändert.
-- Wiederholbar: CREATE TABLE IF NOT EXISTS.
CREATE TABLE IF NOT EXISTS user_offer_defaults (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    assign_processor TINYINT(1) NOT NULL DEFAULT 0,
    assign_dispatcher TINYINT(1) NOT NULL DEFAULT 0,
    assign_sales TINYINT(1) NOT NULL DEFAULT 0,
    pdf_roles_json TEXT NOT NULL,
    function_display_json TEXT NOT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (user_id, tenant_id),
    KEY idx_user_offer_defaults_tenant (tenant_id),
    CONSTRAINT fk_user_offer_defaults_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_offer_defaults_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
