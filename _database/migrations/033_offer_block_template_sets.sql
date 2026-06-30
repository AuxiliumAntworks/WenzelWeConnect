CREATE TABLE IF NOT EXISTS offer_block_template_sets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    code VARCHAR(190) NOT NULL,
    description TEXT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_offer_block_template_sets_code (code),
    KEY idx_offer_block_template_sets_active (is_active),
    KEY idx_offer_block_template_sets_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_block_template_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    template_id INT UNSIGNED NOT NULL,
    block_id INT UNSIGNED NOT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_offer_block_template_item (template_id, block_id),
    KEY idx_offer_block_template_items_template (template_id),
    KEY idx_offer_block_template_items_block (block_id),
    CONSTRAINT fk_offer_block_template_items_template FOREIGN KEY (template_id) REFERENCES offer_block_template_sets(id) ON DELETE CASCADE,
    CONSTRAINT fk_offer_block_template_items_block FOREIGN KEY (block_id) REFERENCES offer_blocks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_block_template_sets
    (id, name, code, description, sort_order, is_active, created_at, updated_at)
VALUES
    (1, 'Standard Stückgut Österreich', 'standard_stueckgut_oesterreich', 'Standardvorlage für Stückgut-Angebote Österreich mit Einleitung, Frachtmatrix, Zuschlägen, Treibstoffzuschlag, SVS und Bedingungen.', 10, 1, NOW(), NOW());

INSERT IGNORE INTO offer_block_template_items (template_id, block_id, sort_order, created_at, updated_at)
SELECT 1, b.id,
    CASE b.code
        WHEN 'intro.signature' THEN 10
        WHEN 'freight.tariff_matrix' THEN 20
        WHEN 'freight.table' THEN 20
        WHEN 'surcharge.delivery_time' THEN 30
        WHEN 'surcharge.transit_time' THEN 40
        WHEN 'surcharge.additional_costs' THEN 50
        WHEN 'surcharge.toll' THEN 60
        WHEN 'surcharge.additional_services' THEN 70
        WHEN 'surcharge.swap_fees' THEN 80
        WHEN 'surcharge.length' THEN 90
        WHEN 'surcharge.hazardous_goods' THEN 100
        WHEN 'surcharge.svs' THEN 110
        WHEN 'surcharge.fuel' THEN 120
        WHEN 'terms.conditions' THEN 130
        ELSE b.sort_order
    END,
    NOW(), NOW()
FROM offer_blocks b
WHERE b.code IN (
    'intro.signature',
    'freight.tariff_matrix',
    'freight.table',
    'surcharge.delivery_time',
    'surcharge.transit_time',
    'surcharge.additional_costs',
    'surcharge.toll',
    'surcharge.additional_services',
    'surcharge.swap_fees',
    'surcharge.length',
    'surcharge.hazardous_goods',
    'surcharge.svs',
    'surcharge.fuel',
    'terms.conditions'
)
ORDER BY sort_order;
