-- 551_offer_block_template_tenant_release.sql
-- Nutzerauftrag 26.11.2026: Angebotsvorlagen (Bausteinvorlagen, /system/settings/block-templates) je Mandant
-- freischalten. In jeder Vorlage wird eingestellt, bei welchen Mandanten sie ausgewählt werden kann:
-- Schalter „Für alle Mandanten (auch künftige)“ (all_tenants) oder einzelne Mandanten (offer_block_template_tenants).
-- Auswirkung auf Bestandsdaten: keine Änderung bestehender Werte. Die neue Spalte all_tenants erhält für alle
-- vorhandenen Vorlagen den Standard 1 (Nutzerentscheidung 26.11.2026: Bestand bleibt für alle Mandanten auswählbar,
-- Verhalten unverändert). Die Zuordnungstabelle startet leer.
-- Wiederholbar: ADD COLUMN IF NOT EXISTS / CREATE TABLE IF NOT EXISTS.
ALTER TABLE offer_block_template_sets
    ADD COLUMN IF NOT EXISTS all_tenants TINYINT(1) NOT NULL DEFAULT 1;

CREATE TABLE IF NOT EXISTS offer_block_template_tenants (
    template_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NULL,
    PRIMARY KEY (template_id, tenant_id),
    KEY idx_offer_block_template_tenants_tenant (tenant_id),
    CONSTRAINT fk_offer_block_template_tenants_template FOREIGN KEY (template_id) REFERENCES offer_block_template_sets(id) ON DELETE CASCADE,
    CONSTRAINT fk_offer_block_template_tenants_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
