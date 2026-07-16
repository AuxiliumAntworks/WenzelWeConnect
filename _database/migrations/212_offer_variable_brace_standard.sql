-- Einheitliche Standardschreibweise für Angebotsvariablen.
-- Die Anwendung löst weiterhin sowohl {xyz} als auch {{xyz}} auf; nur zentral
-- hinterlegte Systemvorbelegungen werden auf die Standardschreibweise gebracht.

UPDATE offer_settings
SET setting_value='{offer_number} / {customer_name} / {offer_date}',
    updated_at=NOW()
WHERE setting_key='pdf_footer_left_template'
  AND setting_value='{{offer_number}} / {{customer_name}} / {{offer_date}}';

UPDATE offer_blocks
SET default_content='{offer.payment_terms_content}',
    updated_at=NOW()
WHERE code='logistics.payment_terms'
  AND default_content='{{offer.payment_terms_content}}';

UPDATE offer_block_instances obi
JOIN offer_blocks ob ON ob.id=obi.block_id
SET obi.content='{offer.payment_terms_content}',
    obi.updated_at=NOW()
WHERE ob.code='logistics.payment_terms'
  AND obi.content='{{offer.payment_terms_content}}';
