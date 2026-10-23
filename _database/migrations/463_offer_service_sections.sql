-- New annual offers only. Existing offers, instances, templates and PDFs are not rewritten.
SET @service_sections_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offers ADD COLUMN IF NOT EXISTS service_sections_version TINYINT UNSIGNED NULL, ALGORITHM=INSTANT;
START TRANSACTION;
SET @service_sections_source = (SELECT id FROM offer_blocks WHERE code='surcharge.additional_services' LIMIT 1);
SET @service_sections_check_sql = IF(@service_sections_source IS NOT NULL,'DO 0',"SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Additional-services library baseline missing'");
PREPARE service_sections_check FROM @service_sections_check_sql;
EXECUTE service_sections_check;
DEALLOCATE PREPARE service_sections_check;
SET @service_sections_new_block = NOT EXISTS(SELECT 1 FROM offer_blocks WHERE code='surcharge.catalog');
SET @service_sections_new_rule = NOT EXISTS(SELECT 1 FROM offer_structure_rules WHERE area_key='road_surcharge');
INSERT INTO offer_structure_rules(area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at)
SELECT 'road_surcharge','Zuschläge','logistics_container',COALESCE((SELECT sort_order+1 FROM offer_structure_rules WHERE area_key='road_additional'),142),1,0,1,NOW(),NOW()
WHERE @service_sections_new_rule=1;
INSERT INTO offer_blocks(category_id,code,name,description,block_type,group_code,sector_code,default_display_number,default_title,default_content,default_data_json,config_json,is_required,is_repeatable,sort_order,is_active,structure_area_key,created_at,updated_at)
SELECT COALESCE((SELECT id FROM offer_block_categories WHERE code='surcharges' LIMIT 1),category_id),'surcharge.catalog','Zuschläge','Zuschläge aus dem Leistungskatalog; eigener Unterbaustein für neue Jahresofferten.',
'surcharge','surcharges','general',NULL,'Zuschläge',NULL,
JSON_OBJECT('editor','service_options','loaded_from_block',true),JSON_OBJECT('editor','service_options'),0,1,105,1,'road_surcharge',NOW(),NOW()
FROM offer_blocks WHERE id=@service_sections_source AND @service_sections_new_block=1;
SET @service_sections_block = (SELECT id FROM offer_blocks WHERE code='surcharge.catalog' LIMIT 1);
SET @service_sections_rule = (SELECT id FROM offer_structure_rules WHERE area_key='road_surcharge' LIMIT 1);
SET @service_sections_source_rule = (SELECT id FROM offer_structure_rules WHERE area_key='road_additional' LIMIT 1);
-- Keep the existing resource ownership/grants: no blanket tenant activation.
SET @service_sections_resources_sql = IF(EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tenant_offer_resources'),
 'INSERT IGNORE INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT resource_kind,CASE WHEN resource_kind=''block'' THEN @service_sections_block ELSE @service_sections_rule END,owner_tenant_id FROM tenant_offer_resources WHERE (resource_kind=''block'' AND resource_id=@service_sections_source AND @service_sections_new_block=1) OR (resource_kind=''structure_rule'' AND resource_id=@service_sections_source_rule AND @service_sections_new_rule=1)', 'DO 0');
PREPARE service_sections_resources FROM @service_sections_resources_sql;
EXECUTE service_sections_resources;
DEALLOCATE PREPARE service_sections_resources;
SET @service_sections_grants_sql = IF(EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tenant_offer_resource_grants'),
 'INSERT IGNORE INTO tenant_offer_resource_grants(resource_kind,resource_id,tenant_id,created_by,created_at) SELECT resource_kind,CASE WHEN resource_kind=''block'' THEN @service_sections_block ELSE @service_sections_rule END,tenant_id,created_by,created_at FROM tenant_offer_resource_grants WHERE (resource_kind=''block'' AND resource_id=@service_sections_source AND @service_sections_new_block=1) OR (resource_kind=''structure_rule'' AND resource_id=@service_sections_source_rule AND @service_sections_new_rule=1)', 'DO 0');
PREPARE service_sections_grants FROM @service_sections_grants_sql;
EXECUTE service_sections_grants;
DEALLOCATE PREPARE service_sections_grants;
COMMIT;
SET SESSION lock_wait_timeout = @service_sections_lock_wait;
