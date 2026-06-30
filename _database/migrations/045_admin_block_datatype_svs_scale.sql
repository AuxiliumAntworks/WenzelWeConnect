-- v164: Admin-Funktion zur Datentyp-Änderung von Bausteinen vorbereiten
-- Fachliche Korrektur: SVS-Versicherung ist ein Staffelbaustein.

UPDATE offer_blocks
SET
    config_json = CASE
        WHEN config_json IS NULL OR TRIM(CAST(config_json AS CHAR)) = '' OR JSON_VALID(config_json) = 0
            THEN JSON_OBJECT('editor', 'scale')
        ELSE JSON_SET(config_json, '$.editor', 'scale')
    END,
    description = CASE
        WHEN description IS NULL OR TRIM(description) = '' OR description LIKE '%SVS%'
            THEN 'Staffelangaben für die SVS-Versicherung nach Warenwert.'
        ELSE description
    END,
    updated_at = NOW()
WHERE code = 'surcharge.svs';
