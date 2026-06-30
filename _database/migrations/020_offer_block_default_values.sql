-- Standard-Werte für Angebotsbausteine
-- Idempotent: kann gefahrlos mehrfach ausgeführt werden.

ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS default_data_json JSON NULL AFTER default_content;

UPDATE offer_blocks
SET default_data_json = JSON_OBJECT(
    'amount', '',
    'percent', '',
    'source_url', '',
    'adjustment_timing', '',
    'free_fields', JSON_OBJECT('field_1', '', 'field_2', ''),
    'loaded_from_block', true
)
WHERE default_data_json IS NULL;

UPDATE offer_blocks SET default_content='Lieferzeiten gemäß Vereinbarung.', default_data_json=COALESCE(default_data_json, JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'loaded_from_block',true)) WHERE code='surcharge.delivery_time';
UPDATE offer_blocks SET default_content='Laufzeiten gemäß Vereinbarung.', default_data_json=COALESCE(default_data_json, JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'loaded_from_block',true)) WHERE code='surcharge.transit_time';
UPDATE offer_blocks SET default_content='Mehrkosten werden nach Aufwand bzw. nach gesonderter Vereinbarung verrechnet.', default_data_json=COALESCE(default_data_json, JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'loaded_from_block',true)) WHERE code='surcharge.additional_costs';
UPDATE offer_blocks SET default_content='Mautzuschläge werden gemäß jeweils gültiger Mautregelung verrechnet.', default_data_json=JSON_SET(COALESCE(default_data_json, JSON_OBJECT()), '$.percent', COALESCE(JSON_UNQUOTE(JSON_EXTRACT(default_data_json, '$.percent')), ''), '$.loaded_from_block', true) WHERE code='surcharge.toll';
UPDATE offer_blocks SET default_content='Zusatzleistungen werden nach tatsächlichem Aufwand und nach Vereinbarung verrechnet.', default_data_json=COALESCE(default_data_json, JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'loaded_from_block',true)) WHERE code='surcharge.additional_services';
UPDATE offer_blocks SET default_content='Tauschgebühren werden gemäß Vereinbarung bzw. gültiger Preisliste verrechnet.', default_data_json=COALESCE(default_data_json, JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'loaded_from_block',true)) WHERE code='surcharge.swap_fees';
UPDATE offer_blocks SET default_content='Längenzuschläge werden bei Überlängen gemäß Vereinbarung verrechnet.', default_data_json=COALESCE(default_data_json, JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'loaded_from_block',true)) WHERE code='surcharge.length';
UPDATE offer_blocks SET default_content='Gefahrgutzuschläge werden entsprechend der Sendungsanforderungen und gesetzlichen Vorgaben verrechnet.', default_data_json=COALESCE(default_data_json, JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'loaded_from_block',true)) WHERE code='surcharge.hazardous_goods';
UPDATE offer_blocks SET default_content='SVS-Versicherung gemäß zentral gepflegter Staffel.', default_data_json=COALESCE(default_data_json, JSON_OBJECT('amount','','percent','','source_url','','adjustment_timing','','free_fields',JSON_OBJECT('field_1','','field_2',''),'loaded_from_block',true)) WHERE code='surcharge.svs';
UPDATE offer_blocks SET default_content='Treibstoffzuschläge werden gemäß zentral gepflegter Treibstoffzuschlagstabelle verrechnet.', default_data_json=JSON_SET(COALESCE(default_data_json, JSON_OBJECT()), '$.source_url', 'https://www.bmaw.gv.at/Themen/Wirtschaftsstandort-Oesterreich/Benzinpreismonitor.html', '$.adjustment_timing', 'Preisanpassung gemäß aktueller Treibstoffzuschlagstabelle.', '$.loaded_from_block', true) WHERE code='surcharge.fuel';
