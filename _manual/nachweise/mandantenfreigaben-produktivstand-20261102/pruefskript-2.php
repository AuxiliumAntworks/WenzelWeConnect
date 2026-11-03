<?php
// Read-only production probe 2: schema state of migrations 397+ and tender without tenant. No writes.
declare(strict_types=1);
$expect=array (
  '397_customer_insurance_prohibition.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'customers.lvs_prohibited_customer',
      1 => 'customers.svs_prohibited_customer',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '398_offer_service_groups.sql' => 
  array (
    'tables' => 
    array (
      0 => 'offer_service_group_events',
    ),
    'columns' => 
    array (
      0 => 'offer_block_instances.service_group_kind',
      1 => 'offer_block_instances.service_group_id',
      2 => 'offer_block_instances.service_group_order',
      3 => 'offer_block_instances.service_group_terms',
      4 => 'offer_block_instances.service_group_deleted_token',
      5 => 'offer_blocks.service_group_kinds',
      6 => 'offer_blocks.service_group_terms',
      7 => 'offer_block_template_sets.service_groups_json',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '402_customer_offer_delivery_preference.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'customers.preferred_offer_delivery',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '403_device_registration_requests.sql' => 
  array (
    'tables' => 
    array (
      0 => 'device_registration_requests',
      1 => 'device_registration_request_events',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '405_parcel_country_matrix_layout.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'freight_tariff_sets.parcel_country_layout',
      1 => 'offer_freight_matrices.parcel_country_layout',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '407_system_news.sql' => 
  array (
    'tables' => 
    array (
      0 => 'system_news',
      1 => 'system_news_images',
      2 => 'system_news_events',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '408_offer_freight_bulkiness.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_freight_matrices.bulkiness_rules_json',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '410_customer_tender_originals.sql' => 
  array (
    'tables' => 
    array (
      0 => 'customer_tender_originals',
      1 => 'customer_tender_original_years',
      2 => 'customer_tender_original_events',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '411_offer_service_piece_goods_scope.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_service_options.piece_goods_scope',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '413_offer_creation_templates.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offers.creation_template_id',
      1 => 'offer_block_template_sets.creation_kind',
    ),
    'indexes' => 
    array (
      0 => 'offer_block_template_sets.uq_offer_template_creation_kind',
    ),
    'data_only' => false,
  ),
  '414_offer_pdf_templates.sql' => 
  array (
    'tables' => 
    array (
      0 => 'offer_pdf_template_events',
    ),
    'columns' => 
    array (
      0 => 'offer_templates.pdf_layout_key',
    ),
    'indexes' => 
    array (
      0 => 'offer_templates.uq_offer_pdf_layout_key',
    ),
    'data_only' => false,
  ),
  '414_system_news_link.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'system_news.link_url',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '417_offer_pdf_template_layout.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_templates.pdf_cover_intro_mode',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '418_offer_template_letterheads.sql' => 
  array (
    'tables' => 
    array (
      0 => 'offer_template_letterheads',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '419_offer_cover_position_layout.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_templates.pdf_cover_layout_json',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '420_offer_intro_layout_validity.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offers.valid_from',
      1 => 'offer_templates.pdf_intro_layout_json',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '427_public_request_goods_return.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'public_lead_requests.goods_return',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '428_daily_offer_company_section.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_templates.pdf_company_section_enabled',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '429_offer_pdf_contact_visibility.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_templates.pdf_contact_blocks_mode',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '431_freight_matrix_price_basis.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'freight_tariff_sets.import_price_basis',
      1 => 'offer_freight_matrices.import_price_basis',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '432_offer_sales_order_mail_default.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_templates.pdf_sales_order_mail_default',
      1 => 'offer_templates.pdf_sales_order_mail_position',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '433_offer_contact_pdf_defaults.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_templates.pdf_contact_defaults_json',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '435_offer_pdf_intro_content.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_templates.pdf_intro_content',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '438_customer_document_responsible_user.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'customer_documents.responsible_user_id',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '446_annual_number_sequences.sql' => 
  array (
    'tables' => 
    array (
      0 => 'number_range_years',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '449_tenant_cooperation_intro_settings.sql' => 
  array (
    'tables' => 
    array (
      0 => 'tenant_cooperation_intro_settings',
      1 => 'tenant_cooperation_intro_audit',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '452_cooperation_mail_deliveries.sql' => 
  array (
    'tables' => 
    array (
      0 => 'cooperation_mail_deliveries',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '453_tenant_document_action_permission_audit.sql' => 
  array (
    'tables' => 
    array (
      0 => 'tenant_document_action_permission_audit',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '454_customer_document_review_notifications.sql' => 
  array (
    'tables' => 
    array (
      0 => 'tenant_document_review_notifications',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '455_customer_document_completion.sql' => 
  array (
    'tables' => 
    array (
      0 => 'tenant_document_operations',
      1 => 'tenant_document_deliveries',
      2 => 'tenant_document_delivery_resolutions',
      3 => 'tenant_document_legacy_binding',
      4 => 'tenant_document_legacy_versions',
      5 => 'tenant_document_request_leases',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '456_customer_document_tenant_ownership.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'customer_documents.tenant_id',
    ),
    'indexes' => 
    array (
      0 => 'customer_documents.idx_customer_documents_tenant_customer',
    ),
    'data_only' => false,
  ),
  '457_offer_structure_block_insert_defaults.sql' => 
  array (
    'tables' => 
    array (
      0 => 'offer_structure_block_defaults',
    ),
    'columns' => 
    array (
      0 => 'offer_block_instances.structure_fixed_area_key',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '460_offer_service_custom_parameters.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offer_service_options.custom_price_mode',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '461_customer_address_map_tenant_ownership.sql' => 
  array (
    'tables' => 
    array (
      0 => 'tenant_address_map_legacy_binding',
    ),
    'columns' => 
    array (
      0 => 'customer_address_maps.tenant_id',
    ),
    'indexes' => 
    array (
      0 => 'customer_address_maps.idx_tenant_customer_map',
      1 => 'customer_address_maps.idx_customer_map_image',
      2 => 'offer_address_maps.idx_offer_address_map_map',
      3 => 'lead_address_maps.idx_lead_address_map_map',
    ),
    'data_only' => false,
  ),
  '462_customer_address_map_write_receipts.sql' => 
  array (
    'tables' => 
    array (
      0 => 'tenant_address_map_write_receipts',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '463_offer_service_sections.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'offers.service_sections_version',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '464_public_transport_orders.sql' => 
  array (
    'tables' => 
    array (
      0 => 'public_transport_orders',
      1 => 'public_transport_order_parts',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '465_customer_time_slot_booking_links.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'customers.time_slot_booking_links_json',
      1 => 'public_transport_orders.booking_link_json',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '466_customer_document_order_form_settings.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'customers.document_order_internal_to',
      1 => 'customers.document_order_booking_link_id',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '467_customer_transport_prices.sql' => 
  array (
    'tables' => 
    array (
      0 => 'customer_transport_prices',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '468_european_holiday_ai.sql' => 
  array (
    'tables' => 
    array (
      0 => 'european_holiday_ai_state',
      1 => 'european_holiday_ai_sources',
      2 => 'european_holiday_ai_runs',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '469_freight_converter_storage.sql' => 
  array (
    'tables' => 
    array (
      0 => 'freight_converter_states',
      1 => 'freight_converter_events',
      2 => 'freight_converter_files',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '470_freight_converter_templates.sql' => 
  array (
    'tables' => 
    array (
      0 => 'freight_converter_templates',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '471_freight_converter_document_templates.sql' => 
  array (
    'tables' => 
    array (
      0 => 'freight_converter_document_templates',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '472_tenant_toll_settings.sql' => 
  array (
    'tables' => 
    array (
      0 => 'tenant_toll_settings',
      1 => 'tenant_toll_settings_audit',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '473_official_toll_tariffs.sql' => 
  array (
    'tables' => 
    array (
      0 => 'official_toll_tariff_versions',
      1 => 'official_toll_tariff_sources',
      2 => 'official_toll_tariff_audit',
    ),
    'columns' => 
    array (
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
  '474_customer_route_toll_vehicle.sql' => 
  array (
    'tables' => 
    array (
    ),
    'columns' => 
    array (
      0 => 'customer_routes.toll_vehicle_json',
    ),
    'indexes' => 
    array (
    ),
    'data_only' => false,
  ),
);
$env=[];foreach(file(getcwd().'/.env',FILE_IGNORE_NEW_LINES)?:[] as $l){if(preg_match('/^\s*(DB_[A-Z]+)\s*=\s*(.*)$/',$l,$m))$env[$m[1]]=trim($m[2]," \t\"'");}
$pdo=new PDO('mysql:host='.($env['DB_HOST']??'localhost').';port='.($env['DB_PORT']??'3306').';dbname='.($env['DB_DATABASE']??'').';charset=utf8mb4',$env['DB_USERNAME']??'',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);unset($env);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');$pdo->beginTransaction();
$tables=array_flip(array_column($pdo->query("SELECT TABLE_NAME t FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(),'t'));
$cols=[];foreach($pdo->query("SELECT TABLE_NAME t,COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()") as $r)$cols[$r['t'].'.'.$r['c']]=1;
$idx=[];foreach($pdo->query("SELECT DISTINCT TABLE_NAME t,INDEX_NAME i FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()") as $r)$idx[$r['t'].'.'.$r['i']]=1;
$out=['migrations'=>[]];
foreach($expect as $mig=>$e){$miss=[];$tot=0;
 foreach($e['tables'] as $t){$tot++;if(!isset($tables[$t]))$miss[]='table '.$t;}
 foreach($e['columns'] as $c){$tot++;if(!isset($cols[$c]))$miss[]='column '.$c;}
 foreach($e['indexes'] as $i){$tot++;if(!isset($idx[$i]))$miss[]='index '.$i;}
 $out['migrations'][$mig]=['status'=>$miss===[]?'angewendet':(count($miss)===$tot?'fehlt':'teilweise'),'missing'=>$miss];}
$tc=array_column($pdo->query("SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tenders'")->fetchAll(),'c');
$sel=array_values(array_intersect(['id','tenant_id','tender_number','title','name','status','customer_id','created_by','created_at','updated_at','deleted_at'],$tc));
$out['tender_columns_available']=$tc;
$out['tenders_without_tenant']=$pdo->query('SELECT '.implode(',',$sel).' FROM tenders WHERE tenant_id IS NULL')->fetchAll();
$ac=array_column($pdo->query("SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs'")->fetchAll(),'c');
$out['audit_columns']=$ac;
$typeCol=current(array_intersect(['entity_type','entity','table_name','object_type'],$ac));$idCol=current(array_intersect(['entity_id','record_id','object_id'],$ac));
if($typeCol&&$idCol&&$out['tenders_without_tenant']){
 $evCols=array_values(array_intersect(['id','created_at','occurred_at','user_id','actor_id','action','event',$typeCol,$idCol],$ac));
 $s=$pdo->prepare('SELECT '.implode(',',$evCols).' FROM audit_logs WHERE '.$typeCol.' IN (\'tender\',\'tenders\') AND '.$idCol.'=? ORDER BY 1 LIMIT 50');
 foreach($out['tenders_without_tenant'] as $t){$s->execute([$t['id']]);$out['tender_audit'][$t['id']]=$s->fetchAll();}
}
$pdo->rollBack();
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),"\n";
