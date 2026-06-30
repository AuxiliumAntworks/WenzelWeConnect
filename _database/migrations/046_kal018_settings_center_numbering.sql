-- KAL-018: Zentrales Einstellungszentrum und flexible Angebotsnummern

INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_number_format', 'ANG-{yyyy}-{number}', 'text', 'Format der Angebotsnummer', 'Format mit Variablen {prefix}, {yy}, {yyyy}, {yymm}, {number}. Beispiele: AN{yy}-{number}, AN-{yyyy}-{number}, AN-{yymm}-{number}.', 1, NOW(), NOW()),
('offer_number_digits', '5', 'number', 'Stellen der laufenden Nummer', 'Anzahl der Stellen für {number}, z. B. 5 ergibt 00001.', 1, NOW(), NOW());

UPDATE offer_settings
SET description='Veraltete Kompatibilitäts-Einstellung. Die Jahreslogik wird ab KAL-018 über offer_number_format gesteuert.', updated_at=NOW()
WHERE setting_key='offer_number_year';
