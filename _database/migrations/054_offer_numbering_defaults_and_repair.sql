-- v209 / Angebotsnummern-Vergabe stabilisieren
-- Legt fehlende Nummernkreis-Einstellungen an und sorgt fuer eine valide naechste Nummer.

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_number_prefix', 'AN', 'text', 'Angebotsnummer Präfix', 'Präfix für Angebotsnummern.', 1, NOW(), NOW()),
('offer_number_format', 'AN{yy}-{number}', 'text', 'Format der Angebotsnummer', 'Variablen: {yy}, {yyyy}, {yymm}, {mm}, {number}, {number:5}.', 1, NOW(), NOW()),
('offer_number_digits', '5', 'number', 'Stellen der laufenden Nummer', 'Anzahl Stellen für {number}.', 1, NOW(), NOW()),
('offer_number_next', '1', 'number', 'Nächste Angebotsnummer', 'Nächste laufende Nummer.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type=VALUES(setting_type),
    label=VALUES(label),
    description=VALUES(description),
    is_active=1,
    updated_at=NOW();

-- Falls offer_number_next leer oder kleiner 1 ist, auf 1 zurücksetzen.
UPDATE offer_settings
SET setting_value='1', updated_at=NOW()
WHERE setting_key='offer_number_next'
  AND (setting_value IS NULL OR setting_value='' OR CAST(setting_value AS UNSIGNED) < 1);
