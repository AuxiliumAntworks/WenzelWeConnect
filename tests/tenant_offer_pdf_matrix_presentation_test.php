<?php
declare(strict_types=1);
$requestedZoneCase=$argv[2]??'direct';$argv[2]='standard';
require __DIR__.'/tenant_offer_pdf_composite_parity_test.php';
$zoneCase=$requestedZoneCase;
contactRoleAssert(in_array($zoneCase,['direct','resolved','model','missing','modes','long','stale'],true),'Unknown zone case');
unset($test['sha256']);
$contactPdo->exec('CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INTEGER,owner_tenant_id INTEGER)');
$contactPdo->exec('CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT,resource_id INTEGER,tenant_id INTEGER)');
$contactPdo->exec("INSERT INTO tenant_offer_resources VALUES('tariff',50,7),('zone_model',5,7)");
$contactPdo->exec('CREATE TABLE freight_zone_model_zones(id INTEGER,zone_model_id INTEGER,zone_number INTEGER,zone_name TEXT)');
$contactPdo->exec('CREATE TABLE freight_zone_model_plz_ranges(zone_id INTEGER,plz_from TEXT,plz_to TEXT,label TEXT,sort_order INTEGER)');
$contactPdo->exec('UPDATE offer_freight_matrices SET source_tariff_set_id=50');
foreach([1,2] as $m){
 for($r=1;$r<=11;$r++){
  $source=$m*7000+$r;
  $label=$zoneCase==='modes'?([1=>'10 EUP',2=>'2 EUP',3=>'WP',4=>'1 EUP · FP',5=>'3 EUP · VP'][$r]??$r.' EUP'):$r.' EUP';
  freightPdfInsert('freight_tariff_price_rows',['id'=>$source,'tariff_set_id'=>50,'row_label'=>$label,'pallet_count'=>$r,'sort_order'=>100-$r,'price'=>999999]);
  $contactPdo->prepare('UPDATE offer_freight_matrix_rows SET source_price_row_id=? WHERE id=?')->execute([$source,$m*1000+$r]);
 }
}
for($z=1;$z<=5;$z++){
 $id=800+$z;$label=$zoneCase==='resolved'?'Zone '.$z:'Zone '.['Nord & Süd','Ost','West','Zentrum','Süd'][$z-1];
 freightPdfInsert('freight_tariff_zones',['id'=>$id,'tariff_set_id'=>50,'zone_name'=>$label,'zone_number'=>$z,'description'=>'Gespeicherte Tarifzone','sort_order'=>6-$z]);
 if(!in_array($zoneCase,['model','missing'],true)){
  foreach([['80','85','PLZ 80–85',20],['74','75','PLZs: 74-75',10],['74','75','74-75',30]] as [$from,$to,$text,$sort])freightPdfInsert('freight_tariff_zone_plz_ranges',['zone_id'=>$id,'country_code'=>'AT','plz_from'=>$from,'plz_to'=>$to,'label'=>$text,'sort_order'=>$sort]);
  if($zoneCase==='long')for($i=10;$i<=98;$i+=2)freightPdfInsert('freight_tariff_zone_plz_ranges',['zone_id'=>$id,'country_code'=>'AT','plz_from'=>(string)$i,'plz_to'=>(string)($i+1),'label'=>'','sort_order'=>$i]);
 }
 if($zoneCase==='model'){
  freightPdfInsert('freight_zone_model_zones',['id'=>900+$z,'zone_model_id'=>5,'zone_number'=>$z,'zone_name'=>$label]);
  freightPdfInsert('freight_zone_model_plz_ranges',['zone_id'=>900+$z,'plz_from'=>'10','plz_to'=>'19','label'=>'PLZ 10–19','sort_order'=>1]);
 }
 $contactPdo->prepare('UPDATE offer_freight_matrix_cells SET source_zone_id=? WHERE zone_no=?')->execute([$zoneCase==='resolved'?0:$id,$z]);
}
$contactPdo->exec('UPDATE offer_freight_matrix_cells SET price=-3 WHERE offer_matrix_row_id=1001 AND zone_no=1');
$contactPdo->exec('UPDATE offer_freight_matrix_cells SET price=0 WHERE offer_matrix_row_id=1002 AND zone_no=1');
if($zoneCase==='stale'){
 $contactPdo->exec("UPDATE offer_freight_matrix_rows SET row_label='' WHERE id=1001");
 $contactPdo->exec("UPDATE offer_freight_matrix_cells SET zone_label='Veralteter Zonentext' WHERE offer_matrix_row_id=1001");
}
foreach(['offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table)$test['content'][$table]=$contactPdo->query('SELECT * FROM '.$table)->fetchAll();
$capturePresentation=static function(array $s)use($contactPdo):array{$contactPdo->beginTransaction();try{return(new App\Tenancy\TenantOfferPdfMatrixPresentation())->capture($contactPdo,$s);}finally{$contactPdo->rollBack();}};
$before=(int)$contactPdo->query('SELECT total_changes()')->fetchColumn();
$test['matrix_presentation']=$capturePresentation($test);
contactRoleAssert((int)$contactPdo->query('SELECT total_changes()')->fetchColumn()===$before,'Matrix capture wrote data');
$legacy=App\Views\OfferContentRenderer::normalizePageBreakHtml(App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null));
$before=$contactPdo->queryCount;$actual=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
contactRoleAssert($contactPdo->queryCount===$before,'Matrix composition read live data');
if($output){foreach(['legacy'=>$legacy,'tenant'=>$actual] as $kind=>$html)file_put_contents($output.'/zones-'.$zoneCase.'-'.$kind.'.html',$html);}
contactRoleAssert($legacy===$actual,'Full matrix presentation differs: '.$zoneCase);
contactRoleAssert(str_contains($actual,'-3,00')&&str_contains($actual,'0,00')&&!str_contains($actual,'999.999'),'Offer prices replaced by current tariff prices');
if($zoneCase!=='missing')contactRoleAssert(str_contains($actual,'PLZs')&&str_contains($actual,$zoneCase==='model'?'10-19':'80-85'),'Postal ranges missing');
else contactRoleAssert(!str_contains($actual,'PLZs'),'Empty ranges added an unwanted postal row');
$without=$test;unset($without['matrix_presentation']);
try{$unadapted=(new App\Tenancy\TenantOfferPdfDocument())->compose($without)['body_html'];contactRoleAssert($unadapted!==$legacy,'Counterproof failed: old matrix output unexpectedly matches');}catch(DomainException $error){contactRoleAssert($zoneCase==='stale','Unexpected old-path rejection');}
if($output){
 $reference=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
 $test['sha256']=hash('sha256',json_encode($test,JSON_THROW_ON_ERROR));$before=$contactPdo->queryCount;
 $candidate=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-zone-parity'))->render($test);
 contactRoleAssert($contactPdo->queryCount===$before,'Matrix PDF read live data');
 foreach(['legacy'=>$reference,'tenant'=>$candidate] as $kind=>$bytes)file_put_contents($output.'/zones-'.$zoneCase.'-'.$kind.'.pdf',$bytes);
 unset($test['sha256']);
}
$reject=static function(callable $call):void{try{$call();}catch(DomainException|LogicException){return;}throw new RuntimeException('Expected matrix presentation rejection');};
$reject(fn()=>(new App\Tenancy\TenantOfferPdfMatrixPresentation())->capture($contactPdo,$test));
foreach(['tenant_id','offer_id'] as $key){$bad=$test;$bad['matrix_presentation'][$key]=99;$reject(fn()=>(new App\Tenancy\TenantOfferPdfDocument())->compose($bad));}
$bad=$test;$bad['content']['offer_freight_matrix_cells'][0]['price']=123456;$reject(fn()=>(new App\Tenancy\TenantOfferPdfDocument())->compose($bad));
foreach(['missing_row','missing_zone','foreign_zone','nested_label'] as $invalid){
 $bad=$test;
 if($invalid==='missing_row')unset($bad['matrix_presentation']['matrices'][1]['rows'][1001]);
 if($invalid==='missing_zone')unset($bad['matrix_presentation']['matrices'][1]['zones'][1]);
 if($invalid==='foreign_zone')$bad['matrix_presentation']['matrices'][1]['zones'][99]=['label'=>'Foreign','plz'=>'00'];
 if($invalid==='nested_label')$bad['matrix_presentation']['matrices'][1]['rows'][1001]['label']=[];
 $reject(fn()=>(new App\Tenancy\TenantOfferPdfDocument())->compose($bad));
}
$emptyRow=$test;$emptyRow['content']['offer_freight_matrix_rows'][]=['id'=>99999,'offer_matrix_id'=>1,'row_label'=>'','sort_order'=>999];
$emptyRow['matrix_presentation']=$capturePresentation($emptyRow);
contactRoleAssert((new App\Tenancy\TenantOfferPdfDocument())->compose($emptyRow)['body_html']===$actual,'Empty saved row changed SQL-join omission');
$duplicate=$test;$duplicate['content']['offer_freight_matrix_rows'][1]['source_price_row_id']=$duplicate['content']['offer_freight_matrix_rows'][0]['source_price_row_id'];
$reject(fn()=>$capturePresentation($duplicate));
// A granted zone from another tariff is still not a valid child of this matrix's tariff.
freightPdfInsert('freight_tariff_sets',['id'=>51,'zone_model_id'=>5]);
freightPdfInsert('freight_tariff_zones',['id'=>99901,'tariff_set_id'=>51,'zone_number'=>1,'zone_name'=>'Foreign zone']);
$contactPdo->exec("INSERT INTO tenant_offer_resources VALUES('tariff',51,9);INSERT INTO tenant_offer_resource_grants VALUES('tariff',51,7)");
$foreignChild=$test;
foreach($foreignChild['content']['offer_freight_matrix_cells'] as &$cell)if((int)$cell['offer_matrix_id']===1&&(int)$cell['zone_no']===1)$cell['source_zone_id']=99901;unset($cell);
$reject(fn()=>$capturePresentation($foreignChild));
$initial=$test['matrix_presentation'];$contactPdo->exec("UPDATE freight_tariff_price_rows SET row_label='Geänderter aktueller Tariftext' WHERE id=7001");
contactRoleAssert($capturePresentation($test)!==$initial,'Next capture missed current label');
contactRoleAssert((new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html']===$actual,'Frozen output followed live tariff change');
$contactPdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=9 WHERE resource_kind='tariff'");$reject(fn()=>$capturePresentation($test));
$contactPdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('tariff',50,7)");contactRoleAssert(is_array($capturePresentation($test)),'Explicit tariff grant lost');
$contactPdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='tariff'");$reject(fn()=>$capturePresentation($test));
$contactPdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=7 WHERE resource_kind='tariff'");
if($zoneCase==='model'){
 $contactPdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=9 WHERE resource_kind='zone_model'");$reject(fn()=>$capturePresentation($test));
 $contactPdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('zone_model',5,7)");contactRoleAssert(is_array($capturePresentation($test)),'Explicit model grant lost');
 $contactPdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='zone_model'");$reject(fn()=>$capturePresentation($test));
 $contactPdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=7 WHERE resource_kind='zone_model'");
}
$contactPdo->prepare('UPDATE freight_tariff_price_rows SET row_label=? WHERE id=7001')->execute([$zoneCase==='modes'?'10 EUP':'1 EUP']);
echo 'PASS matrix presentation '.$zoneCase.': complete document, prices, postal labels/order, read-only capture, frozen output, ownership/grants and revocation.'.PHP_EOL;
