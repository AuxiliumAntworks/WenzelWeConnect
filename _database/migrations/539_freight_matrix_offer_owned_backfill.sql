-- Migration 539: Frachtmatrix angebotsgebunden – Bestand (Paket 3), benötigt Migration 538
-- Nutzerauftrag 23.11.2026 (_manual/frachtmatrix-angebotsgebunden.md): jede Angebotsmatrix erhält eine eigene Kopie.
-- Maßgeblich sind die Preise im PDF (Nutzerentscheidung): Quelle ist das Angebots-Abbild offer_freight_matrices/_rows/
-- _cells, aus dem das PDF erzeugt wird; Preiszeilen offer_freight_tariff_lines sind damit identisch (lesend geprüft).
-- Zweck:
--   A) je Abbild eine eigene Matrix: Kopfdaten der bisherigen Matrix; Zonenmodell-Name/-Absendeort/Paketversand als
--      Kopie (vorrangig vom Zonenmodell des Abbilds wie bisher im PDF, sonst der bisherigen Matrix); alle Zonen der
--      bisherigen Matrix plus nur im Abbild vorhandene Zonen; Zeilen je Abbildzeile mit Bezeichnung/Sortierung/Hinweis
--      der bisherigen Matrixzeile wie bisher in der Bearbeitungsmaske (ohne solche aus dem Abbild) und Preisen aus dem
--      Abbild (= PDF); übrige Zeilen der bisherigen Matrix mit ihren Preisen; Zonen-PLZ aus den bisherigen Matrixzonen,
--      ohne solche wie bisher im PDF aus dem Zonenmodell (gleiche Zonennummer und Zonenname),
--   B) Verweise umstellen: Preiszeilen, Abbild, Bausteindaten freight_tariff_set_id, Zonenaufschläge, Mandantenzuordnung,
--   C) Bausteine, die auf eine bisherige Matrix ohne eigenes Abbild verweisen (Produktion 23.11.2026: nur deaktivierte),
--      erhalten eine unveränderte Kopie dieser Matrix.
-- Auswirkung auf Bestandsdaten: neue Datensätze in freight_tariff_sets/_zones/_zone_plz_ranges/_price_rows/_prices und
-- tenant_offer_resources; geändert werden nur Verweis-IDs in offer_freight_tariff_lines (tariff_set_id, price_row_id,
-- zone_id), offer_freight_matrices.source_tariff_set_id, offer_freight_matrix_rows.source_price_row_id,
-- offer_freight_matrix_cells.source_zone_id, offer_freight_price_adjustments.tariff_set_id und der Wert
-- freight_tariff_set_id in offer_block_instances.data_json (nur dieser Wert, übriger Text unverändert).
-- Preise, Bezeichnungen, PDF-Inhalte, Archive und die bisherigen zentralen Matrizen/Zonenmodelle bleiben unverändert.
-- Sicherung der betroffenen Datensätze vor Ausführung durch den Agenten (außerhalb des Projektordners).
-- Wiederholbar: jeder Schritt überspringt bereits übernommene Datensätze.

-- A1) Eigene Matrix je Angebots-Abbild
INSERT INTO freight_tariff_sets (name, description, tariff_basis, pallet_type_code, pallet_type_name, pallet_length_cm,
    pallet_width_cm, pallet_height_cm, loading_equipment_code, loading_equipment_name, country_code, zone_model_id,
    country_scope, matrix_key, max_weight_kg, max_weight_from_kg, max_weight_to_kg, valid_from, valid_to, currency,
    is_default, is_active, created_by, updated_by, created_at, updated_at, parcel_country_layout, import_price_basis,
    owner_offer_id, owner_block_instance_id, source_offer_matrix_id, migrated_from_tariff_set_id, zone_model_name,
    zone_model_sender_location, is_parcel_shipping)
SELECT s.name, s.description, s.tariff_basis, s.pallet_type_code, s.pallet_type_name, s.pallet_length_cm,
    s.pallet_width_cm, s.pallet_height_cm, s.loading_equipment_code, s.loading_equipment_name, s.country_code, s.zone_model_id,
    s.country_scope, CONCAT('offer_import_owned_m', m.id), s.max_weight_kg, s.max_weight_from_kg, s.max_weight_to_kg,
    s.valid_from, s.valid_to, s.currency, 0, s.is_active, s.created_by, s.updated_by, s.created_at, NOW(),
    COALESCE(m.parcel_country_layout, s.parcel_country_layout), COALESCE(m.import_price_basis, s.import_price_basis),
    m.offer_id, m.block_instance_id, m.id, s.id, COALESCE(zmm.name, zm.name),
    COALESCE(zmm.sender_location_label, zm.sender_location_label), COALESCE(zmm.is_parcel_shipping, zm.is_parcel_shipping, 0)
FROM offer_freight_matrices m
JOIN offers o ON o.id = m.offer_id
JOIN freight_tariff_sets s ON s.id = m.source_tariff_set_id
LEFT JOIN freight_zone_models zmm ON zmm.id = m.zone_model_id
LEFT JOIN freight_zone_models zm ON zm.id = s.zone_model_id
WHERE s.owner_offer_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_sets x WHERE x.source_offer_matrix_id = m.id);

-- A2a) Alle Zonen der bisherigen Matrix (wie bisher in der Bearbeitungsmaske)
INSERT INTO freight_tariff_zones (tariff_set_id, zone_number, zone_name, description, sort_order, created_at, updated_at,
    migrated_from_zone_id)
SELECT ns.id, oz.zone_number, oz.zone_name, oz.description, oz.sort_order, NOW(), NOW(), oz.id
FROM freight_tariff_sets ns
JOIN freight_tariff_zones oz ON oz.tariff_set_id = ns.migrated_from_tariff_set_id
WHERE ns.source_offer_matrix_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_zones x WHERE x.tariff_set_id = ns.id);

-- A2b) Zonen, die nur im Abbild vorkommen
INSERT INTO freight_tariff_zones (tariff_set_id, zone_number, zone_name, description, sort_order, created_at, updated_at,
    migrated_from_zone_id)
SELECT ns.id, c.zone_no, COALESCE(NULLIF(MAX(c.zone_label), ''), CONCAT('Zone ', c.zone_no)), NULL, c.zone_no * 10,
    NOW(), NOW(), NULL
FROM freight_tariff_sets ns
JOIN offer_freight_matrix_cells c ON c.offer_matrix_id = ns.source_offer_matrix_id
WHERE ns.source_offer_matrix_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_zones x WHERE x.tariff_set_id = ns.id AND x.zone_number = c.zone_no)
GROUP BY ns.id, c.zone_no;

-- A3a) Je Abbildzeile eine Zeile; Bezeichnung, Sortierung und Hinweis der bisherigen Matrixzeile (Bearbeitungsmaske)
INSERT INTO freight_tariff_price_rows (tariff_set_id, pallet_count, weight_from_kg, weight_to_kg, row_label, info_text,
    sort_order, created_at, updated_at, hint_text, source_offer_matrix_row_id, migrated_from_price_row_id)
SELECT ns.id, GREATEST(COALESCE(op.pallet_count, r.pallet_count, 0), 0), op.weight_from_kg, op.weight_to_kg,
    COALESCE(op.row_label, r.row_label), op.info_text, IF(op.id IS NULL, GREATEST(r.sort_order, 0), op.sort_order),
    NOW(), NOW(), IF(op.id IS NULL, r.hint_text, op.hint_text), r.id, op.id
FROM freight_tariff_sets ns
JOIN offer_freight_matrix_rows r ON r.offer_matrix_id = ns.source_offer_matrix_id
LEFT JOIN freight_tariff_price_rows op ON op.id = r.source_price_row_id AND op.tariff_set_id = ns.migrated_from_tariff_set_id
WHERE ns.source_offer_matrix_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_price_rows x WHERE x.source_offer_matrix_row_id = r.id);

-- A3b) Übrige Zeilen der bisherigen Matrix (ohne Abbildzeile), z. B. für ältere Preiszeilen desselben Bausteins
INSERT INTO freight_tariff_price_rows (tariff_set_id, pallet_count, weight_from_kg, weight_to_kg, row_label, info_text,
    sort_order, created_at, updated_at, hint_text, source_offer_matrix_row_id, migrated_from_price_row_id)
SELECT ns.id, op.pallet_count, op.weight_from_kg, op.weight_to_kg, op.row_label, op.info_text, op.sort_order, NOW(), NOW(),
    op.hint_text, NULL, op.id
FROM freight_tariff_sets ns
JOIN freight_tariff_price_rows op ON op.tariff_set_id = ns.migrated_from_tariff_set_id
WHERE ns.source_offer_matrix_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_price_rows x WHERE x.tariff_set_id = ns.id AND x.migrated_from_price_row_id = op.id);

-- A4a) Preise der Abbildzeilen aus den Abbildzellen (= PDF)
INSERT INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, currency, created_at, updated_at)
SELECT ns.id, nr.id, nz.id, c.price, LEFT(c.currency, 3), NOW(), NOW()
FROM freight_tariff_sets ns
JOIN offer_freight_matrix_cells c ON c.offer_matrix_id = ns.source_offer_matrix_id
JOIN freight_tariff_price_rows nr ON nr.source_offer_matrix_row_id = c.offer_matrix_row_id
JOIN freight_tariff_zones nz ON nz.tariff_set_id = ns.id AND nz.zone_number = c.zone_no
WHERE ns.source_offer_matrix_id IS NOT NULL
ON DUPLICATE KEY UPDATE net_price = freight_tariff_prices.net_price;

-- A4b) Preise der übrigen Zeilen aus der bisherigen Matrix
INSERT INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, currency, created_at, updated_at)
SELECT ns.id, nr.id, nz.id, p.net_price, p.currency, NOW(), NOW()
FROM freight_tariff_sets ns
JOIN freight_tariff_price_rows nr ON nr.tariff_set_id = ns.id AND nr.source_offer_matrix_row_id IS NULL
JOIN freight_tariff_prices p ON p.price_row_id = nr.migrated_from_price_row_id
JOIN freight_tariff_zones nz ON nz.tariff_set_id = ns.id AND nz.migrated_from_zone_id = p.zone_id
WHERE ns.source_offer_matrix_id IS NOT NULL
ON DUPLICATE KEY UPDATE net_price = freight_tariff_prices.net_price;

-- B1) Preiszeilen des Angebots auf die eigene Matrix umstellen (Zuordnung über die Abbildzelle; leere Zeilen-/Zonen-
--     verweise bleiben leer)
UPDATE offer_freight_tariff_lines l
JOIN offer_freight_matrix_cells c ON c.source_offer_line_id = l.id
JOIN freight_tariff_sets ns ON ns.source_offer_matrix_id = c.offer_matrix_id
JOIN freight_tariff_price_rows nr ON nr.source_offer_matrix_row_id = c.offer_matrix_row_id
JOIN freight_tariff_zones nz ON nz.tariff_set_id = ns.id AND nz.zone_number = c.zone_no
SET l.tariff_set_id = ns.id,
    l.price_row_id = IF(l.price_row_id IS NULL, NULL, nr.id),
    l.zone_id = IF(l.zone_id IS NULL, NULL, nz.id)
WHERE l.offer_id = ns.owner_offer_id
  AND l.tariff_set_id = ns.migrated_from_tariff_set_id;

-- B1b) Weitere Preiszeilen desselben Angebots/Bausteins/derselben bisherigen Matrix ohne Abbildzelle: Zeile über die
--      bisherige Matrixzeile, Zone über die Zonennummer; nicht vorhandene Zeilen-/Zonenverweise bleiben unverändert
UPDATE offer_freight_tariff_lines l
JOIN freight_tariff_sets ns ON ns.owner_offer_id = l.offer_id AND ns.owner_block_instance_id = l.block_instance_id
    AND ns.migrated_from_tariff_set_id = l.tariff_set_id AND ns.source_offer_matrix_id IS NOT NULL
LEFT JOIN freight_tariff_zones oz ON oz.id = l.zone_id AND oz.tariff_set_id = l.tariff_set_id
LEFT JOIN freight_tariff_zones nz ON nz.tariff_set_id = ns.id AND nz.migrated_from_zone_id = oz.id
SET l.tariff_set_id = ns.id,
    l.price_row_id = COALESCE((SELECT MIN(x.id) FROM freight_tariff_price_rows x
        WHERE x.tariff_set_id = ns.id AND x.migrated_from_price_row_id = l.price_row_id), l.price_row_id),
    l.zone_id = COALESCE(nz.id, l.zone_id);

-- B2) Zonenaufschläge des Angebots
UPDATE offer_freight_price_adjustments a
JOIN freight_tariff_sets ns ON ns.owner_offer_id = a.offer_id AND ns.owner_block_instance_id = a.block_instance_id
    AND ns.migrated_from_tariff_set_id = a.tariff_set_id AND ns.source_offer_matrix_id IS NOT NULL
SET a.tariff_set_id = ns.id;

-- B3) Bausteindaten: nur den Wert freight_tariff_set_id ersetzen (übriger gespeicherter Text bleibt unverändert)
UPDATE offer_block_instances b
JOIN freight_tariff_sets ns ON ns.owner_block_instance_id = b.id AND ns.source_offer_matrix_id IS NOT NULL
    AND ns.migrated_from_tariff_set_id = CAST(NULLIF(JSON_VALUE(b.data_json, '$.freight_tariff_set_id'), '') AS UNSIGNED)
SET b.data_json = REGEXP_REPLACE(b.data_json,
        CONCAT('"freight_tariff_set_id":([[:space:]]*)"?', ns.migrated_from_tariff_set_id, '"?(?![0-9])'),
        CONCAT('"freight_tariff_set_id":\\1', ns.id))
WHERE b.data_json LIKE '%"freight_tariff_set_id"%';

-- B4) Abbild auf die eigene Matrix umstellen
UPDATE offer_freight_matrix_rows r
JOIN freight_tariff_price_rows nr ON nr.source_offer_matrix_row_id = r.id
SET r.source_price_row_id = nr.id
WHERE r.source_price_row_id IS NULL OR r.source_price_row_id <> nr.id;

UPDATE offer_freight_matrix_cells c
JOIN freight_tariff_sets ns ON ns.source_offer_matrix_id = c.offer_matrix_id
JOIN freight_tariff_zones nz ON nz.tariff_set_id = ns.id AND nz.zone_number = c.zone_no
SET c.source_zone_id = nz.id
WHERE c.source_zone_id IS NULL OR c.source_zone_id <> nz.id;

UPDATE offer_freight_matrices m
JOIN freight_tariff_sets ns ON ns.source_offer_matrix_id = m.id
SET m.source_tariff_set_id = ns.id
WHERE m.source_tariff_set_id <> ns.id;

-- C1) Bausteine mit Verweis auf eine bisherige Matrix ohne eigenes Abbild: unveränderte Kopie
INSERT INTO freight_tariff_sets (name, description, tariff_basis, pallet_type_code, pallet_type_name, pallet_length_cm,
    pallet_width_cm, pallet_height_cm, loading_equipment_code, loading_equipment_name, country_code, zone_model_id,
    country_scope, matrix_key, max_weight_kg, max_weight_from_kg, max_weight_to_kg, valid_from, valid_to, currency,
    is_default, is_active, created_by, updated_by, created_at, updated_at, parcel_country_layout, import_price_basis,
    owner_offer_id, owner_block_instance_id, source_offer_matrix_id, migrated_from_tariff_set_id, zone_model_name,
    zone_model_sender_location, is_parcel_shipping)
SELECT s.name, s.description, s.tariff_basis, s.pallet_type_code, s.pallet_type_name, s.pallet_length_cm,
    s.pallet_width_cm, s.pallet_height_cm, s.loading_equipment_code, s.loading_equipment_name, s.country_code, s.zone_model_id,
    s.country_scope, CONCAT('offer_import_owned_b', b.id, '_', s.id), s.max_weight_kg, s.max_weight_from_kg,
    s.max_weight_to_kg, s.valid_from, s.valid_to, s.currency, 0, s.is_active, s.created_by, s.updated_by, s.created_at, NOW(),
    s.parcel_country_layout, s.import_price_basis, b.offer_id, b.id, NULL, s.id, zm.name, zm.sender_location_label,
    COALESCE(zm.is_parcel_shipping, 0)
FROM offer_block_instances b
JOIN freight_tariff_sets s ON s.id = CAST(NULLIF(JSON_VALUE(b.data_json, '$.freight_tariff_set_id'), '') AS UNSIGNED)
LEFT JOIN freight_zone_models zm ON zm.id = s.zone_model_id
WHERE b.data_json LIKE '%"freight_tariff_set_id"%'
  AND s.owner_offer_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_sets x WHERE x.owner_block_instance_id = b.id
                  AND x.migrated_from_tariff_set_id = s.id AND x.source_offer_matrix_id IS NULL);

-- C2) Zonen, Zeilen und Preise dieser Kopien
INSERT INTO freight_tariff_zones (tariff_set_id, zone_number, zone_name, description, sort_order, created_at, updated_at,
    migrated_from_zone_id)
SELECT ns.id, oz.zone_number, oz.zone_name, oz.description, oz.sort_order, NOW(), NOW(), oz.id
FROM freight_tariff_sets ns
JOIN freight_tariff_zones oz ON oz.tariff_set_id = ns.migrated_from_tariff_set_id
WHERE ns.owner_block_instance_id IS NOT NULL AND ns.source_offer_matrix_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_zones x WHERE x.tariff_set_id = ns.id);

INSERT INTO freight_tariff_price_rows (tariff_set_id, pallet_count, weight_from_kg, weight_to_kg, row_label, info_text,
    sort_order, created_at, updated_at, hint_text, source_offer_matrix_row_id, migrated_from_price_row_id)
SELECT ns.id, op.pallet_count, op.weight_from_kg, op.weight_to_kg, op.row_label, op.info_text, op.sort_order, NOW(), NOW(),
    op.hint_text, NULL, op.id
FROM freight_tariff_sets ns
JOIN freight_tariff_price_rows op ON op.tariff_set_id = ns.migrated_from_tariff_set_id
WHERE ns.owner_block_instance_id IS NOT NULL AND ns.source_offer_matrix_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_price_rows x WHERE x.tariff_set_id = ns.id);

INSERT INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, currency, created_at, updated_at)
SELECT ns.id, nr.id, nz.id, p.net_price, p.currency, NOW(), NOW()
FROM freight_tariff_sets ns
JOIN freight_tariff_prices p ON p.tariff_set_id = ns.migrated_from_tariff_set_id
JOIN freight_tariff_price_rows nr ON nr.tariff_set_id = ns.id AND nr.migrated_from_price_row_id = p.price_row_id
JOIN freight_tariff_zones nz ON nz.tariff_set_id = ns.id AND nz.migrated_from_zone_id = p.zone_id
WHERE ns.owner_block_instance_id IS NOT NULL AND ns.source_offer_matrix_id IS NULL
ON DUPLICATE KEY UPDATE net_price = freight_tariff_prices.net_price;

-- C3) Bausteindaten dieser Bausteine umstellen
UPDATE offer_block_instances b
JOIN freight_tariff_sets ns ON ns.owner_block_instance_id = b.id AND ns.source_offer_matrix_id IS NULL
    AND ns.migrated_from_tariff_set_id = CAST(NULLIF(JSON_VALUE(b.data_json, '$.freight_tariff_set_id'), '') AS UNSIGNED)
SET b.data_json = REGEXP_REPLACE(b.data_json,
        CONCAT('"freight_tariff_set_id":([[:space:]]*)"?', ns.migrated_from_tariff_set_id, '"?(?![0-9])'),
        CONCAT('"freight_tariff_set_id":\\1', ns.id))
WHERE b.data_json LIKE '%"freight_tariff_set_id"%';

-- D1) PLZ der eigenen Zonen aus der bisherigen Matrixzone
INSERT INTO freight_tariff_zone_plz_ranges (zone_id, country_code, plz_from, plz_to, label, sort_order, created_at, updated_at)
SELECT nz.id, r.country_code, r.plz_from, r.plz_to, r.label, r.sort_order, NOW(), NOW()
FROM freight_tariff_zones nz
JOIN freight_tariff_sets ns ON ns.id = nz.tariff_set_id AND ns.owner_offer_id IS NOT NULL
JOIN freight_tariff_zone_plz_ranges r ON r.zone_id = nz.migrated_from_zone_id
WHERE NOT EXISTS (SELECT 1 FROM freight_tariff_zone_plz_ranges x WHERE x.zone_id = nz.id);

-- D2) Ohne PLZ in der bisherigen Matrixzone: PLZ des Zonenmodells wie bisher im PDF (gleiche Nummer und Zonenname)
INSERT INTO freight_tariff_zone_plz_ranges (zone_id, country_code, plz_from, plz_to, label, sort_order, created_at, updated_at)
SELECT nz.id, zm.country_code, mr.plz_from, mr.plz_to, mr.label, mr.sort_order, NOW(), NOW()
FROM freight_tariff_zones nz
JOIN freight_tariff_sets ns ON ns.id = nz.tariff_set_id AND ns.owner_offer_id IS NOT NULL
JOIN freight_tariff_zones oz ON oz.id = nz.migrated_from_zone_id
JOIN freight_tariff_sets os ON os.id = oz.tariff_set_id
JOIN freight_zone_models zm ON zm.id = os.zone_model_id
JOIN freight_zone_model_zones mz ON mz.zone_model_id = zm.id
    AND (oz.zone_number = 0 OR mz.zone_number = oz.zone_number)
    AND mz.zone_name IN (oz.zone_name, CONCAT('Zone ', oz.zone_name),
                         REGEXP_REPLACE(oz.zone_name, '^[Zz][Oo][Nn][Ee][[:space:]]+', ''))
JOIN freight_zone_model_plz_ranges mr ON mr.zone_id = mz.id
WHERE NOT EXISTS (SELECT 1 FROM freight_tariff_zone_plz_ranges x WHERE x.zone_id = oz.id)
  AND NOT EXISTS (SELECT 1 FROM freight_tariff_zone_plz_ranges y WHERE y.zone_id = nz.id);

-- E) Mandantenzuordnung der eigenen Matrizen = Mandant des Angebots (Bestand: Bestandsmandant)
INSERT INTO tenant_offer_resources (resource_kind, resource_id, owner_tenant_id)
SELECT 'tariff', ns.id, COALESCE(o.tenant_id, (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1))
FROM freight_tariff_sets ns
JOIN offers o ON o.id = ns.owner_offer_id
WHERE ns.owner_offer_id IS NOT NULL
  AND COALESCE(o.tenant_id, (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)) IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM tenant_offer_resources x WHERE x.resource_kind = 'tariff' AND x.resource_id = ns.id);
