<?php
$positionKeys=['items','freightLines'];
$readPositions=static fn()=>array_intersect_key($overview->data(1,$w,9940),array_flip($positionKeys));
$referencePositions=static function()use($pdo,$positionKeys):array{
 $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
 try{return array_intersect_key((new App\Services\OfferShowDataServiceOverviewReference())->sections($pdo,9940),array_flip($positionKeys));}finally{if($pdo->inTransaction())$pdo->rollBack();}
};
$comparePositions=static function(string $case)use($readPositions,$referencePositions):void{repairAssert($readPositions()===$referencePositions(),'Position reference mismatch: '.$case);};
$comparePositions('tariff schema not ready');$positionCases=1;
$addOverviewColumns('offer_items',['gross_total'=>'DECIMAL(12,2)']);
$addOverviewColumns('freight_tariff_sets',['name'=>'VARCHAR(150)','country_code'=>'CHAR(2)','zone_model_id'=>'INT','country_scope'=>'VARCHAR(30)','tariff_basis'=>'VARCHAR(30)','pallet_type_code'=>'VARCHAR(40)','pallet_type_name'=>'VARCHAR(80)','loading_equipment_code'=>'VARCHAR(40)','loading_equipment_name'=>'VARCHAR(80)','max_weight_from_kg'=>'INT','max_weight_to_kg'=>'INT','currency'=>'CHAR(3)','is_active'=>'INT','is_default'=>'INT']);
$addOverviewColumns('freight_zone_models',['country_code'=>'CHAR(2)','name'=>'VARCHAR(150)','sender_location_label'=>'VARCHAR(150)','is_active'=>'INT']);
$addOverviewColumns('freight_tariff_zones',['zone_number'=>'INT','zone_name'=>'VARCHAR(150)']);
$addOverviewColumns('freight_tariff_price_rows',['pallet_count'=>'INT','row_label'=>'VARCHAR(150)']);
$addOverviewColumns('offer_freight_tariff_lines',['tariff_set_id'=>'INT','zone_id'=>'INT','price_row_id'=>'INT']);
repairAssert(App\Services\FreightMatrixCatalogService::tariffReady($pdo),'Position fixture tariff schema not ready');
$comparePositions('empty');$positionCases++;
$pdo->exec("INSERT INTO freight_tariff_sets(id,name,country_code,is_active) VALUES(9970,'Historischer Tarif','AT',1),(9971,'Anderer Tarif','DE',1),(9972,'Fremder Tarif','IT',1)");
$pdo->exec("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES('tariff',9970,$w),('tariff',9971,$w),('tariff',9972,$g)");
$pdo->exec("INSERT INTO freight_tariff_zones(id,tariff_set_id,zone_number,zone_name) VALUES(9970,9970,1,'Zone A'),(9971,9971,1,'Zone B'),(9972,9972,1,'Geheime Zone')");
$pdo->exec("INSERT INTO freight_tariff_price_rows(id,tariff_set_id,pallet_count,row_label) VALUES(9970,9970,9,'9 Pal.'),(9971,9971,9,'Andere Zeile'),(9972,9972,9,'Geheime Zeile')");
$pdo->exec('INSERT INTO freight_tariff_prices(id,tariff_set_id,zone_id,price_row_id,net_price) VALUES(9970,9970,9970,9970,999.99)');
$pdo->exec("INSERT INTO offer_block_instances(id,offer_id,title,is_enabled) VALUES(9970,9940,'LTL/FTL ohne Matrix',1),(9971,9943,'Fremder Baustein',1)");
$pdo->exec("INSERT INTO offer_items(id,offer_id,item_type,title,description,quantity,unit,unit_price,net_total,gross_total,is_optional,sort_order) VALUES(9970,9940,'service','Position B','Text & Inhalt',2,'Pal.',20.89,41.78,50.14,1,20),(9971,9940,'service','Position A','Unverändert',1,'Stk.',7,7,8.40,0,10),(9972,9943,'service','Fremde Position','SECRET',1,'Stk.',987,987,987,0,0)");
$pdo->exec("INSERT INTO offer_freight_tariff_lines(id,offer_id,block_instance_id,tariff_set_id,zone_id,price_row_id,pallet_count,quantity,net_price,net_total,sort_order,note) VALUES(9970,9940,9970,9970,9970,9970,9,9,20.89,188.01,20,'Palettentausch bereits berücksichtigt'),(9971,9940,9970,9970,9970,9970,9,1,25.76,25.76,10,'Zweiter gespeicherter Wert'),(9972,9943,9971,9972,9972,9972,9,1,999,999,0,'SECRET')");
$comparePositions('saved prices duplicate source references no offer matrix');$positionCases++;
$expected=$readPositions();repairAssert(array_column($expected['items'],'id')===[9971,9970]&&array_column($expected['freightLines'],'id')===[9971,9970],'Position order or offer scope changed');
repairAssert(array_column($expected['freightLines'],'net_price')===['25.76','20.89'],'Saved prices replaced by current tariff');
$pdo->exec('UPDATE freight_tariff_sets SET is_active=0 WHERE id=9970');$comparePositions('inactive historical tariff');$positionCases++;
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=9970');$comparePositions('inactive historical block');$positionCases++;
$pdo->exec('UPDATE offer_freight_tariff_lines SET tariff_set_id=999998,zone_id=999998,price_row_id=999998,block_instance_id=999998 WHERE id=9970');
$comparePositions('deleted historical source references');$positionCases++;$saved=$readPositions()['freightLines'][1];repairAssert($saved['net_price']==='20.89'&&$saved['row_label']===null&&$saved['tariff_name']===null,'Missing source did not preserve saved values');
$pdo->exec('UPDATE offer_freight_tariff_lines SET tariff_set_id=NULL,zone_id=NULL,price_row_id=NULL,block_instance_id=NULL WHERE id=9970');$comparePositions('manual freight without source references');$positionCases++;
$restoreLine=static function()use($pdo):void{$pdo->exec('UPDATE offer_freight_tariff_lines SET tariff_set_id=9970,zone_id=9970,price_row_id=9970,block_instance_id=9970 WHERE id=9970');};$restoreLine();
$positionState=static function()use($pdo,$w):string{$data=[(new App\Tenancy\TenantOfferContentSnapshot($pdo))->capture($w,9940)];foreach(['freight_tariff_sets','freight_tariff_zones','freight_tariff_price_rows','freight_tariff_prices','tenant_offer_resources','tenant_offer_resource_grants']as$t)$data[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll();return serialize($data);};
$before=$positionState();$readPositions();repairAssert($before===$positionState(),'Position read wrote saved content/catalogs');
foreach(['tariff_set_id=9972,zone_id=9972,price_row_id=9972','zone_id=9972','price_row_id=9972','zone_id=9971','price_row_id=9971','block_instance_id=9971']as$change){
 $pdo->exec('UPDATE offer_freight_tariff_lines SET '.$change.' WHERE id=9970');$page=$overview->data(1,$w,9940);
 repairAssert($page['freightLines']===[]&&count($page['positionErrors'])===1&&$page['items']===$expected['items'],'Invalid reference leaked/partially published or hid ordinary items');
 repairAssert(!str_contains(json_encode([$page['freightLines'],$page['positionErrors']]),'Geheime'),'Foreign catalog label leaked in error');$restoreLine();
}
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='tariff' AND resource_id=9970");
repairAssert($readPositions()['freightLines']===[],'Revoked owner resource shown');
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('tariff',9970,$w,1,NOW())");$comparePositions('explicitly shared tariff');$positionCases++;
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='tariff' AND resource_id=9970 AND tenant_id=$w");repairAssert($readPositions()['freightLines']===[],'Revoked grant shown');
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='tariff' AND resource_id=9970");
$old=$readPositions();OfferOverviewTestPdo::$beforeHeader=static function()use($other):void{$other->beginTransaction();try{$other->exec("UPDATE offer_freight_tariff_lines SET net_price=21.50,net_total=193.50 WHERE id=9970");$other->exec("UPDATE freight_tariff_sets SET name='Aktualisierter Name' WHERE id=9970");$other->commit();}catch(Throwable $e){$other->rollBack();throw $e;}};
repairAssert($readPositions()===$old,'Mixed price/catalog generations in a single snapshot');$fresh=$readPositions();repairAssert($fresh['freightLines'][1]['net_price']==='21.50'&&$fresh['freightLines'][1]['tariff_name']==='Aktualisierter Name','Next snapshot missed saved changes');
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try{repairAssert($readPositions()===$fresh,'Sysadmin without membership cannot read positions');$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readPositions());$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readPositions());}finally{$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");}
echo "Offer positions: $positionCases native existing item/freight projections; stored prices, missing/inactive sources, no matrix requirement, ownership/grant/revocation, invalid child references, consistent snapshot and account boundaries passed.\n";
