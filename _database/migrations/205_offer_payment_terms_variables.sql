-- Zahlungsbedingungen in bereits migrierten Installationen auf dynamische
-- Angebotsvariablen umstellen. Die fachlichen Werte werden erst bei der
-- Ausgabe aus dem Kundenstamm bzw. den Einstellungen ermittelt.

UPDATE offer_blocks
SET default_content='{{offer.payment_terms_content}}',
    default_data_json=JSON_OBJECT(
        'editor', 'free_text',
        'system_content', 'customer_payment_terms',
        'content_mode', 'variables',
        'default_edit_status', 'complete',
        'loaded_from_block', TRUE
    ),
    config_json=JSON_OBJECT('editor', 'free_text', 'system_content', 'customer_payment_terms'),
    updated_at=NOW()
WHERE code='logistics.payment_terms';

UPDATE offer_block_instances obi
JOIN offer_blocks b ON b.id=obi.block_id
SET obi.content='{{offer.payment_terms_content}}',
    obi.data_json=JSON_SET(
        JSON_REMOVE(
            CASE WHEN JSON_VALID(obi.data_json) THEN obi.data_json ELSE JSON_OBJECT() END,
            '$.content', '$.payment_terms_text', '$.invoice_cycle_text',
            '$.payment_terms_source', '$.invoice_cycle_source', '$.daily_price'
        ),
        '$.editor', 'free_text',
        '$.system_content', 'customer_payment_terms',
        '$.content_mode', 'variables',
        '$.default_edit_status', 'complete',
        '$.loaded_from_block', TRUE
    ),
    obi.edit_status='complete',
    obi.updated_at=NOW()
WHERE b.code='logistics.payment_terms';
