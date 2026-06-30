-- v312: Automatische Kundennummern über zentralen Nummernkreis
INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('customer_number_prefix', 'K', 'text', 'Kundennummer Präfix', 'Präfix für automatisch vergebene Kundennummern.', 1, NOW(), NOW()),
('customer_number_format', 'K{number:5}', 'text', 'Format der Kundennummer', 'Variablen: {prefix}, {yy}, {yyyy}, {yymm}, {mm}, {number}, {number:5}. Beispiel: K{number:5} = K00003.', 1, NOW(), NOW()),
('customer_number_digits', '5', 'number', 'Stellen der Kundennummer', 'Anzahl Stellen für {number}.', 1, NOW(), NOW()),
('customer_number_next', '1', 'number', 'Nächste Kundennummer', 'Nächste laufende Kundennummer.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();

-- Den nächsten Zähler mindestens auf die nächste freie numerische Kundennummer setzen,
-- sofern bestehende Nummern im Standardmuster K00001/K00002/... vorhanden sind.
UPDATE offer_settings os
JOIN (
    SELECT GREATEST(COALESCE(MAX(CAST(SUBSTRING(main_customer_number, 2) AS UNSIGNED)), 0) + 1, 1) AS next_no
    FROM customers
    WHERE main_customer_number REGEXP '^K[0-9]+$'
) x ON os.setting_key = 'customer_number_next'
SET os.setting_value = CAST(GREATEST(CAST(os.setting_value AS UNSIGNED), x.next_no) AS CHAR),
    os.updated_at = NOW();
