-- Nutzerauftrag 11.11.2026: Preiserhöhungstool je Angebot (Vorschau, Übernehmen auf Knopfdruck, Rückgängig).
-- Zweck: Protokoll jeder übernommenen Erhöhung mit dem vollständigen Vorher-Stand je Baustein bzw. Frachtmatrix
--        (Rückgängig stellt exakt diesen Stand wieder her) und dem Hash des Nachher-Stands (Rückgängig nur, solange
--        der betroffene Teil danach nicht bearbeitet wurde).
-- Auswirkung auf Bestandsdaten: keine; nur neue, leere Tabellen. Angebote, PDFs und Archive bleiben unverändert.
-- Kompatibel mit dem bisherigen Code (Tabellen werden dort nicht verwendet). Wiederholbar über IF NOT EXISTS.
CREATE TABLE IF NOT EXISTS offer_price_increase_runs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NULL,
    percents_json TEXT NOT NULL,
    summary_json TEXT NULL,
    status ENUM('applied','undone') NOT NULL DEFAULT 'applied',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    undone_by INT UNSIGNED NULL,
    undone_at DATETIME NULL,
    KEY idx_offer_price_increase_runs_offer (offer_id, status, id),
    CONSTRAINT fk_offer_price_increase_runs_offer FOREIGN KEY (offer_id) REFERENCES offers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_price_increase_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_id INT UNSIGNED NOT NULL,
    target_type ENUM('block','freight') NOT NULL,
    block_instance_id INT UNSIGNED NULL,
    tariff_set_id INT UNSIGNED NULL,
    before_json LONGTEXT NOT NULL,
    after_sha256 CHAR(64) NOT NULL,
    changes_json LONGTEXT NOT NULL,
    KEY idx_offer_price_increase_items_run (run_id),
    CONSTRAINT fk_offer_price_increase_items_run FOREIGN KEY (run_id) REFERENCES offer_price_increase_runs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
