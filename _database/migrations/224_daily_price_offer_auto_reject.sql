-- Automatischer Ablehnungsgrund für versendete reine Tagespreisangebote,
-- die nach 2 Tagen weiterhin keinen finalen Status besitzen.

INSERT INTO offer_rejection_reasons
    (label, sort_order, is_active, created_at, updated_at)
SELECT 'Keine Rückmeldung', 35, 1, NOW(), NOW()
WHERE NOT EXISTS (
    SELECT 1
    FROM offer_rejection_reasons
    WHERE LOWER(TRIM(label))=LOWER('Keine Rückmeldung')
);
