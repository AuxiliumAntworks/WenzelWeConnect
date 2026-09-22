<?php
// Runs only in the guarded disposable MariaDB database.
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w");
$pdo->exec('ALTER TABLE offer_blocks ADD default_data_json TEXT');
$pdo->exec('ALTER TABLE freight_tariff_sets ADD zone_model_id INT');
$pdo->exec("UPDATE offer_blocks SET default_data_json='{\"tariff_set_id\":1}' WHERE id=1");
$pdo->exec('UPDATE freight_tariff_sets SET zone_model_id=1 WHERE id=1');
$pdo->exec('CREATE TABLE freight_tariff_prices(id INT PRIMARY KEY,tariff_set_id INT,zone_id INT,price_row_id INT,net_price DECIMAL(12,2))');
$pdo->exec('INSERT INTO freight_tariff_prices VALUES(1,1,1,1,10),(2,2,2,2,99)');
$input=['offer'=>['tenant_id'=>$w],'offer_block_instances'=>[['block_id'=>1]]];
$catalogs=new App\Tenancy\TenantOfferPdfCatalogs($pdo);
$capture=static function(array $input)use($pdo,$catalogs,$w):array{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{return $catalogs->capture($w,$input);}finally{$pdo->rollBack();}
};
$first=$capture($input);
repairAssert(isset($first['block'][1],$first['tariff'][1],$first['zone_model'][1],$first['tariff_children'][1]['prices'][1]),'Transitive dependencies not captured');
repairAssert(!isset($first['tariff'][2])&&!isset($first['tariff_children'][1]['prices'][2]),'Unreferenced tariff leaked into snapshot');
$pdo->exec('UPDATE freight_tariff_prices SET net_price=11 WHERE id=1');
$next=$capture($input);
repairAssert(json_encode($next)!==json_encode($first)&&$first['tariff_children'][1]['prices'][1]['net_price']==='10.00','Price mutation not reflected or old snapshot changed');
$viaChild=$capture(['offer'=>['tenant_id'=>$w],'offer_freight_matrix_rows'=>[['source_price_row_id'=>1]]]);
repairAssert(isset($viaChild['tariff'][1]),'Implicit source-price parent not captured');
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='tariff' AND resource_id=1");
$fails(fn()=>$capture($input));
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('tariff',1,$w,1,NOW())");
$capture($input);
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='tariff' AND resource_id=1 AND tenant_id=$w");
$fails(fn()=>$capture($input));
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='tariff' AND resource_id=1");
$pdo->exec('UPDATE freight_tariff_prices SET zone_id=2 WHERE id=1');
$fails(fn()=>$capture($input));
$pdo->exec('UPDATE freight_tariff_prices SET zone_id=1 WHERE id=1');
$pdo->exec("UPDATE offer_blocks SET default_data_json='{\"block_id\":1}' WHERE id=1");
$cycle=$capture($input);repairAssert(count($cycle['block'])===1,'Repeated catalog references not bounded');
$pdo->exec("UPDATE offer_blocks SET default_data_json='{broken' WHERE id=1");
$fails(fn()=>$capture($input));
echo "PDF catalog snapshots: transitive ownership, exact tariff children, price changes, implicit parent references, revoked grants, corrupt prices/JSON and cyclic references passed.\n";
