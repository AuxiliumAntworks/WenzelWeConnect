-- Bestehende Angebots-Einleitungen auf die kombinierte Standarddarstellung
-- nachziehen. Die getrennte Darstellung bleibt anschließend im Baustein
-- weiterhin auswählbar.

UPDATE offer_block_instances i
LEFT JOIN offer_blocks b ON b.id=i.block_id
SET i.page_break_before=0,
    i.page_break_after=0,
    i.data_json=JSON_SET(
        IF(JSON_VALID(i.data_json), i.data_json, JSON_OBJECT()),
        '$.page_break_mode', 'none',
        '$.page_break_before', false,
        '$.page_break_after', false
    ),
    i.updated_at=NOW()
WHERE i.block_code='intro.signature'
   OR b.group_code='intro'
   OR b.block_type='intro_text';
