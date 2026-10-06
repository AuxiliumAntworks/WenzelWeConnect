<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_composite_parity_test.php';
$service=new App\Tenancy\TenantOfferPdfMatrixLabels();
$capture=static function(array $s)use($service,$contactPdo):array{$contactPdo->beginTransaction();try{return $service->capture($contactPdo,$s);}finally{$contactPdo->rollBack();}};
$reject=static function(callable $call):void{try{$call();}catch(DomainException|LogicException){return;}throw new RuntimeException('Expected matrix label rejection');};
$reject(fn()=>$service->capture($contactPdo,$test));
$bad=$test;$bad['content']['offer']['tenant_id']=9;$reject(fn()=>$capture($bad));
$bad=$test;$bad['tenant_id']=9;$bad['content']['offer']['tenant_id']=9;$bad['design']['tenant_id']=9;$reject(fn()=>$capture($bad));
foreach(['tenant_id','offer_id'] as $key){$bad=$test;$bad['matrix_labels'][$key]=99;$reject(fn()=>$service->label($bad,1,'not used'));}
$bad=$test;unset($bad['matrix_labels']['labels'][1]);$reject(fn()=>$service->label($bad,1,'not used'));
foreach(['LDM','KG','SHIPMENT','PAL','OTHER'] as $basis){
 foreach(['EUP','UNKNOWN','default',''] as $code){
  $sample=$test;$sample['content']['offer_freight_matrices'][0]['price_basis']=$basis;$sample['content']['offer_freight_matrices'][0]['load_unit_code']=$code;
  $group=['tariff_basis'=>$basis,'pallet_code'=>$code,'pallet'=>'Europalette Angebot'];
  $before=(int)$contactPdo->query('SELECT total_changes()')->fetchColumn();
  $got=$capture($sample)['labels'][1];
  contactRoleAssert((int)$contactPdo->query('SELECT total_changes()')->fetchColumn()===$before,'Capture wrote data');
  $old=App\Services\OfferFreightPdfDataService::firstColumnLabel($group,[]);
  contactRoleAssert($got===$old,'Legacy heading differs for '.$basis.'/'.$code.': '.$got.' != '.$old);
 }
}
$initial=$test['matrix_labels'];
$contactPdo->exec("UPDATE freight_pallet_types SET short_label='EP-NEU' WHERE code='EUP'");
contactRoleAssert($capture($test)['labels'][1]==='EP-NEU','Capture missed current master label');
contactRoleAssert($service->label($test,1,'')===$initial['labels'][1],'Frozen label changed with master data');
$contactPdo->exec("UPDATE freight_pallet_types SET short_label='' WHERE code='EUP'");
contactRoleAssert($capture($test)['labels'][1]==='EUP','Blank abbreviation lost code fallback');
$contactPdo->exec("DELETE FROM freight_pallet_types WHERE code='EUP'");
contactRoleAssert($capture($test)['labels'][1]==='EUP','Missing unit lost existing code fallback');
$sample=$test;$sample['content']['offer_block_instances'][1]['data_json']='{}';
foreach($sample['content']['offer_block_instances'] as &$b)if($b['id']===120)$b['data_json']=json_encode(['freight_matrix_basis_pallet_type_code'=>'OVERRIDE']);unset($b);
contactRoleAssert($capture($sample)['labels'][1]==='OVERRIDE','Saved block unit override lost');
$contactPdo->exec("INSERT INTO freight_pallet_types VALUES ('EUP','Global pallet','EU','999','999')");
// Optional legacy label schema may be absent; keep the code fallback without DDL.
$missingDb=new ContactTestPdo();$missingDb->exec('CREATE TABLE offers(id INTEGER,tenant_id INTEGER);INSERT INTO offers VALUES(10,7)');
$missingDb->beginTransaction();
try{contactRoleAssert($service->capture($missingDb,$test)['labels']===[1=>'EUP',2=>'EUP'],'Missing optional label table changed fallback');}finally{$missingDb->rollBack();}
$missingColumnDb=new ContactTestPdo();$missingColumnDb->exec("CREATE TABLE offers(id INTEGER,tenant_id INTEGER);INSERT INTO offers VALUES(10,7);CREATE TABLE freight_pallet_types(code TEXT);INSERT INTO freight_pallet_types VALUES('EUP')");
$missingColumnDb->beginTransaction();
try{contactRoleAssert($service->capture($missingColumnDb,$test)['labels']===[1=>'EUP',2=>'EUP'],'Missing short-label column changed fallback');}finally{$missingColumnDb->rollBack();}
contactRoleAssert(count($missingColumnDb->query('PRAGMA table_info(freight_pallet_types)')->fetchAll())===1,'Capture changed optional schema');
echo 'PASS matrix labels: 20 legacy combinations, code/name fallbacks, block override, read-only capture, immutable values and identity boundaries.'.PHP_EOL;
