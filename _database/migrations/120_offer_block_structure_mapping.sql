-- v1057: direkte Zuordnung von Bausteinen zu Angebots-Strukturbereichen
ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS structure_area_key VARCHAR(80) NULL AFTER group_code;

-- Eindeutige Systembausteine vorbelegen. Nicht eindeutig klassifizierbare
-- individuelle Bausteine bleiben NULL und verwenden weiterhin den Fallback.
UPDATE offer_blocks SET structure_area_key='front'
WHERE code IN ('cover.customer','intro.signature');

UPDATE offer_blocks SET structure_area_key='logistics_container'
WHERE code IN ('logistics.services','logistics.bundle');

UPDATE offer_blocks SET structure_area_key='road_destination'
WHERE code='route.destinations';

UPDATE offer_blocks SET structure_area_key='road_freight'
WHERE code IN ('freight.table','freight.spot','freight_costs.spot');

UPDATE offer_blocks SET structure_area_key='road_transit'
WHERE code='surcharge.transit_time';

UPDATE offer_blocks SET structure_area_key='road_additional'
WHERE code='surcharge.additional_services';

UPDATE offer_blocks SET structure_area_key='charges_extra'
WHERE code='surcharge.additional_costs';

UPDATE offer_blocks SET structure_area_key='charges_insurance'
WHERE code='surcharge.svs';

UPDATE offer_blocks SET structure_area_key='charges_surcharge'
WHERE code IN (
    'surcharge.toll','surcharge.fuel','surcharge.swap_fees',
    'surcharge.length','surcharge.hazardous_goods'
);

UPDATE offer_blocks SET structure_area_key='contact_container'
WHERE code='wenzel.contact_group';

UPDATE offer_blocks SET structure_area_key='contact_company'
WHERE code='wenzel.contact_placeholder';

UPDATE offer_blocks SET structure_area_key='contact_persons'
WHERE code='wenzel.contact_persons_placeholder';

UPDATE offer_blocks SET structure_area_key='contact_booking'
WHERE code='wenzel.booking_contact_placeholder';

UPDATE offer_blocks SET structure_area_key='terms'
WHERE code LIKE 'terms.%' OR code LIKE 'custom.text.offert_%';
