-- Folgemigration für Installationen, auf denen Migration 226 bereits in ihrer
-- früheren Form ausgeführt wurde: Der separate Zahlungsbedingungen-Baustein
-- wird entfernt; die Ausgabe erfolgt über {offer.customer_payment_terms}.

UPDATE offer_structure_rules
SET is_active=0, updated_at=NOW()
WHERE area_key IN ('payment_terms', 'logistics_payment_terms');

UPDATE offer_blocks
SET is_required=0,
    is_active=0,
    description='Technische Altdatenquelle; die Ausgabe erfolgt über {offer.customer_payment_terms} innerhalb der Offert- und Übernahmebedingungen.',
    updated_at=NOW()
WHERE code='logistics.payment_terms';

UPDATE offer_block_instances obi
JOIN offer_blocks b ON b.id=obi.block_id
SET obi.is_enabled=0,
    obi.updated_at=NOW()
WHERE b.code='logistics.payment_terms';

DELETE ti
FROM offer_block_template_items ti
JOIN offer_blocks b ON b.id=ti.block_id
WHERE b.code='logistics.payment_terms';

UPDATE offer_settings
SET label='PDF-Schriftgröße Offertbedingungen',
    description='Schriftgröße für den gesamten Baustein Offert- und Übernahmebedingungen einschließlich der eingebetteten kundenspezifischen Zahlungsbedingungen (pt).',
    updated_at=NOW()
WHERE setting_key='pdf_font_size_offer_terms';
