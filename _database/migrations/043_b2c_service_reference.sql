-- v159: Zusatzleistung B2C mit Verweis auf bestehende Avisogebühr
-- Idempotent: kann gefahrlos mehrfach ausgefuehrt werden.

ALTER TABLE offer_service_options
    ADD COLUMN IF NOT EXISTS linked_service_option_id INT UNSIGNED NULL AFTER price_value,
    ADD COLUMN IF NOT EXISTS price_note VARCHAR(255) NULL AFTER linked_service_option_id,
    ADD INDEX IF NOT EXISTS idx_offer_service_options_linked_service (linked_service_option_id);

INSERT INTO offer_service_options
    (title, description, price_mode, price_value, linked_service_option_id, price_note, countries_json, is_active, sort_order, created_at, updated_at)
SELECT
    'Zustellung an Privatempfänger / B2C',
    'Zustellung an Privatempfänger bzw. B2C-Sendungen. Die Zusatzleistung wird als prozentualer Aufschlag auf die Frachtkosten abgebildet und verweist auf die separat gepflegte Avisogebühr.',
    'percent',
    25.0000,
    (SELECT id FROM offer_service_options ref WHERE ref.title LIKE 'Avisogebühr%' OR ref.title LIKE 'Avisogebuehr%' OR ref.title LIKE '%Aviso%' ORDER BY ref.sort_order, ref.title, ref.id LIMIT 1),
    'zzgl. Avisogebühr',
    JSON_ARRAY(),
    1,
    180,
    NOW(),
    NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM offer_service_options WHERE title IN ('Zustellung an Privatempfänger / B2C', 'Zustellung an Privatempfaenger / B2C')
);

UPDATE offer_service_options
SET
    price_mode = 'percent',
    price_value = 25.0000,
    linked_service_option_id = COALESCE(
        linked_service_option_id,
        (SELECT id FROM (SELECT id FROM offer_service_options ref WHERE ref.title LIKE 'Avisogebühr%' OR ref.title LIKE 'Avisogebuehr%' OR ref.title LIKE '%Aviso%' ORDER BY ref.sort_order, ref.title, ref.id LIMIT 1) x)
    ),
    price_note = COALESCE(NULLIF(price_note, ''), 'zzgl. Avisogebühr'),
    updated_at = NOW()
WHERE title IN ('Zustellung an Privatempfänger / B2C', 'Zustellung an Privatempfaenger / B2C');
