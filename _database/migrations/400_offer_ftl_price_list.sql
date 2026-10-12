-- Additive, repeatable catalog entry. No existing offer, template or tariff is changed.
-- Requires migration 398 (service_group_kinds).
START TRANSACTION;
INSERT IGNORE INTO offer_block_categories (code,name,description,sort_order,is_active,created_at,updated_at)
VALUES ('ftl_price_list','FTL-Preisliste','Verkaufspreise je FTL nach Land und Entladeort',37,1,NOW(),NOW());
INSERT IGNORE INTO offer_blocks
(category_id,group_code,sector_code,structure_area_key,code,name,description,block_type,
 default_title,default_display_number,default_content,default_data_json,default_text_align,
 config_json,is_required,is_repeatable,sort_order,is_active,service_group_kinds,service_group_terms,created_at,updated_at)
SELECT c.id,'freight_costs','road','road_freight','freight.ftl_price_list','FTL-Preisliste',
 'Excel-Preisliste mit gemeinsamem Ladeort, Ländern, Entladestellen und Verkaufspreisen je FTL.',
 'freight_table','FTL-Preisliste','','',
 JSON_OBJECT('editor','ftl_price_list','ftl_price_list',JSON_OBJECT('loading_place','','source','','rows',JSON_ARRAY()),'text_align','left','post_content',''),
 'left',JSON_OBJECT('editor','ftl_price_list'),0,1,165,1,JSON_ARRAY('ftl','ltl_ftl'),0,NOW(),NOW()
FROM offer_block_categories c WHERE c.code='ftl_price_list';
INSERT IGNORE INTO offer_block_sector_map(block_id,sector_code,sort_order,created_at,updated_at)
SELECT id,'road',165,NOW(),NOW() FROM offer_blocks WHERE code='freight.ftl_price_list';
COMMIT;
