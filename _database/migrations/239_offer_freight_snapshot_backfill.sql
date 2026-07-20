CREATE TABLE IF NOT EXISTS offer_freight_matrices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NULL,
    offer_id INT NOT NULL,
    block_instance_id INT NULL,
    source_tariff_set_id INT NULL,
    zone_model_id INT NULL,
    name VARCHAR(255) NOT NULL,
    origin_label VARCHAR(255) NULL,
    destination_label VARCHAR(255) NULL,
    freight_type VARCHAR(80) NULL,
    load_unit_code VARCHAR(80) NULL,
    load_unit_name VARCHAR(255) NULL,
    weight_from_kg DECIMAL(12,2) NULL,
    weight_to_kg DECIMAL(12,2) NULL,
    height_cm DECIMAL(12,2) NULL,
    stackable VARCHAR(20) NULL,
    price_basis VARCHAR(80) NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'EUR',
    valid_from DATE NULL,
    valid_to DATE NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'offer_specific',
    is_customized TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT NULL,
    updated_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    KEY idx_offer_freight_matrices_offer (offer_id, block_instance_id),
    KEY idx_offer_freight_matrices_source (source_tariff_set_id),
    KEY idx_offer_freight_matrices_zone_model (zone_model_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_freight_matrix_rows (
    id INT AUTO_INCREMENT PRIMARY KEY,
    offer_matrix_id INT NOT NULL,
    source_price_row_id INT NULL,
    row_label VARCHAR(255) NOT NULL,
    pallet_count INT NULL,
    quantity_from DECIMAL(12,2) NULL,
    quantity_to DECIMAL(12,2) NULL,
    sort_order INT NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    KEY idx_offer_freight_matrix_rows_matrix (offer_matrix_id),
    KEY idx_offer_freight_matrix_rows_source (source_price_row_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_freight_matrix_cells (
    id INT AUTO_INCREMENT PRIMARY KEY,
    offer_matrix_id INT NOT NULL,
    offer_matrix_row_id INT NOT NULL,
    source_zone_id INT NULL,
    source_offer_line_id INT NULL,
    zone_no INT NOT NULL,
    zone_label VARCHAR(120) NULL,
    price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    currency VARCHAR(10) NOT NULL DEFAULT 'EUR',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    KEY idx_offer_freight_matrix_cells_matrix (offer_matrix_id),
    KEY idx_offer_freight_matrix_cells_row (offer_matrix_row_id),
    KEY idx_offer_freight_matrix_cells_zone (zone_no, source_zone_id),
    KEY idx_offer_freight_matrix_cells_line (source_offer_line_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_freight_snapshot_migration_issues (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    block_instance_id INT UNSIGNED NULL,
    source_tariff_set_id INT UNSIGNED NULL,
    issue_code VARCHAR(80) NOT NULL,
    details VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_offer_freight_snapshot_issue (offer_id, block_instance_id, source_tariff_set_id, issue_code),
    KEY idx_offer_freight_snapshot_issue_code (issue_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_freight_snapshot_migration_issues
    (offer_id, block_instance_id, source_tariff_set_id, issue_code, details)
SELECT bi.offer_id, bi.id, refs.tariff_set_id, 'missing_legacy_tariff_set',
       'Die im Altangebot referenzierte Frachtmatrix ist nicht mehr vorhanden.'
FROM offer_block_instances bi
JOIN (
    SELECT id,
           CAST(COALESCE(
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.freight_tariff_set_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.tariff_set_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.freight_matrix_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.matrix_id')), '')
           ) AS UNSIGNED) AS tariff_set_id
    FROM offer_block_instances
) refs ON refs.id=bi.id AND refs.tariff_set_id > 0
LEFT JOIN freight_tariff_sets s ON s.id=refs.tariff_set_id
WHERE s.id IS NULL;

INSERT INTO offer_freight_tariff_lines
    (offer_id, block_instance_id, tariff_set_id, zone_id, price_row_id, pallet_count,
     route_label, from_text, to_text, net_price, quantity, net_total, note, sort_order,
     created_by, updated_by, created_at, updated_at)
SELECT bi.offer_id, bi.id, s.id, z.id, r.id, r.pallet_count,
       CONCAT('Frachtkosten ', s.country_code, ' · ', z.zone_name),
       r.row_label, z.zone_name, p.net_price, 1.000, p.net_price,
       'Einmalig aus der referenzierten Alt-Matrix in das Angebot übernommen.',
       (r.sort_order * 1000 + z.sort_order), bi.created_by, bi.updated_by, NOW(), NOW()
FROM offer_block_instances bi
JOIN (
    SELECT id,
           CAST(COALESCE(
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.freight_tariff_set_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.tariff_set_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.freight_matrix_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.matrix_id')), '')
           ) AS UNSIGNED) AS tariff_set_id
    FROM offer_block_instances
) refs ON refs.id=bi.id AND refs.tariff_set_id > 0
JOIN freight_tariff_sets s ON s.id=refs.tariff_set_id
JOIN freight_tariff_prices p ON p.tariff_set_id=s.id
JOIN freight_tariff_price_rows r ON r.id=p.price_row_id
JOIN freight_tariff_zones z ON z.id=p.zone_id
WHERE NOT EXISTS (
    SELECT 1 FROM offer_freight_tariff_lines existing
    WHERE existing.offer_id=bi.offer_id AND existing.block_instance_id=bi.id
);

INSERT INTO offer_freight_matrices
    (offer_id, block_instance_id, source_tariff_set_id, zone_model_id, name,
     origin_label, destination_label, load_unit_code, load_unit_name,
     weight_from_kg, weight_to_kg, height_cm, stackable, price_basis, currency,
     valid_from, valid_to, status, is_customized, created_by, updated_by, created_at, updated_at)
SELECT l.offer_id, l.block_instance_id, l.tariff_set_id, s.zone_model_id,
       COALESCE(NULLIF(s.name,''), CONCAT('Frachtkosten Angebot ', l.offer_id)),
       s.country_code, COALESCE(NULLIF(s.country_scope,''), s.country_code),
       COALESCE(NULLIF(s.pallet_type_code,''), NULLIF(s.loading_equipment_code,'')),
       COALESCE(NULLIF(s.pallet_type_name,''), NULLIF(s.loading_equipment_name,'')),
       s.max_weight_from_kg, COALESCE(s.max_weight_to_kg,s.max_weight_kg),
       s.pallet_height_cm, NULL, s.tariff_basis,
       COALESCE(NULLIF(s.currency,''),'EUR'), s.valid_from, s.valid_to,
       'offer_specific', 1, MIN(l.created_by), MIN(l.updated_by), MIN(l.created_at), NOW()
FROM offer_freight_tariff_lines l
LEFT JOIN freight_tariff_sets s ON s.id=l.tariff_set_id
WHERE l.tariff_set_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM offer_freight_matrices m
      WHERE m.offer_id=l.offer_id
        AND m.source_tariff_set_id=l.tariff_set_id
        AND (m.block_instance_id <=> l.block_instance_id)
  )
GROUP BY l.offer_id, l.block_instance_id, l.tariff_set_id;

INSERT INTO offer_freight_matrix_rows
    (offer_matrix_id, source_price_row_id, row_label, pallet_count, sort_order, created_at, updated_at)
SELECT m.id, l.price_row_id, COALESCE(NULLIF(MAX(l.from_text),''), CONCAT('Zeile ',l.price_row_id)),
       MAX(l.pallet_count), MIN(l.sort_order), MIN(l.created_at), NOW()
FROM offer_freight_matrices m
JOIN offer_freight_tariff_lines l
  ON l.offer_id=m.offer_id AND l.tariff_set_id=m.source_tariff_set_id
 AND (l.block_instance_id <=> m.block_instance_id)
WHERE l.price_row_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM offer_freight_matrix_rows r
      WHERE r.offer_matrix_id=m.id AND r.source_price_row_id=l.price_row_id
  )
GROUP BY m.id, l.price_row_id;

INSERT INTO offer_freight_matrix_cells
    (offer_matrix_id, offer_matrix_row_id, source_zone_id, source_offer_line_id,
     zone_no, zone_label, price, currency, created_at, updated_at)
SELECT m.id, r.id, l.zone_id, l.id, COALESCE(z.zone_number,0),
       COALESCE(NULLIF(l.to_text,''), z.zone_name), l.net_price, COALESCE(NULLIF(s.currency,''),'EUR'),
       l.created_at, NOW()
FROM offer_freight_matrices m
JOIN offer_freight_tariff_lines l
  ON l.offer_id=m.offer_id AND l.tariff_set_id=m.source_tariff_set_id
 AND (l.block_instance_id <=> m.block_instance_id)
JOIN offer_freight_matrix_rows r
  ON r.offer_matrix_id=m.id AND r.source_price_row_id=l.price_row_id
LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id
LEFT JOIN freight_tariff_sets s ON s.id=l.tariff_set_id
WHERE NOT EXISTS (
    SELECT 1 FROM offer_freight_matrix_cells c
    WHERE c.offer_matrix_id=m.id AND c.source_offer_line_id=l.id
);

INSERT IGNORE INTO offer_freight_snapshot_migration_issues
    (offer_id, block_instance_id, source_tariff_set_id, issue_code, details)
SELECT bi.offer_id, bi.id, refs.tariff_set_id, 'snapshot_without_cells',
       'Die Alt-Matrix konnte nicht vollständig in Angebotszellen überführt werden.'
FROM offer_block_instances bi
JOIN (
    SELECT id,
           CAST(COALESCE(
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.freight_tariff_set_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.tariff_set_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.freight_matrix_id')), ''),
               NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data_json, '$.matrix_id')), '')
           ) AS UNSIGNED) AS tariff_set_id
    FROM offer_block_instances
) refs ON refs.id=bi.id AND refs.tariff_set_id > 0
LEFT JOIN offer_freight_matrices m
  ON m.offer_id=bi.offer_id AND m.block_instance_id=bi.id AND m.source_tariff_set_id=refs.tariff_set_id
LEFT JOIN offer_freight_matrix_cells c ON c.offer_matrix_id=m.id
GROUP BY bi.offer_id, bi.id, refs.tariff_set_id
HAVING COUNT(c.id)=0;
