-- User decision 12.10.2026: ** = Inselzuschlag, separate additional service, on request.
-- Existing entries and existing offers are never overwritten. Re-runnable.
INSERT INTO offer_service_options
(title,description,service_type,price_mode,price_value,countries_json,sector_codes_json,category_code,category_codes_json,is_active,sort_order,created_at,updated_at)
SELECT 'Inselzuschlag','Für Inselzustellungen in den mit ** gekennzeichneten Ländern der Paket-Ländertabelle. Preis auf Anfrage.',
'additional_service','on_request',NULL,
JSON_ARRAY('DE','DK','EE','FI','FR','HR','NL','SE','NO'),JSON_ARRAY('road'),'piece_goods',JSON_ARRAY('piece_goods'),1,100,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_service_options WHERE title='Inselzuschlag');
