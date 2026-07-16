-- Deckblatt und Einleitung standardmäßig auf einer gemeinsamen PDF-Seite ausgeben.
-- Die getrennte Darstellung bleibt am Einleitungsbaustein auswählbar.

UPDATE offer_blocks
SET default_page_break_before=0,
    default_page_break_after=0,
    default_data_json=JSON_SET(
        IF(JSON_VALID(default_data_json), default_data_json, JSON_OBJECT()),
        '$.page_break_mode', 'none',
        '$.page_break_before', false,
        '$.page_break_after', false
    ),
    updated_at=NOW()
WHERE code='intro.signature' OR group_code='intro' OR block_type='intro_text';
