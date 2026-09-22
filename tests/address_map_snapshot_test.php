<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
use App\Services\AddressMapService;
use App\Services\AddressMapSnapshotService as Storage;
use App\Services\AddressMapImageService as Image;
use App\Services\AddressMapPdfService as Pdf;
$pdo=portalFixture();
$schema=file_get_contents(__DIR__.'/../_database/migrations/319_customer_address_maps.sql');
$schema=str_replace('id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY','id INTEGER PRIMARY KEY AUTOINCREMENT',$schema);
$schema=preg_replace('/^    INDEX .*\n/m','',$schema);$schema=preg_replace('/,?\s*\) ENGINE=[^;]+;/m',');',$schema);$pdo->exec($schema);
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,customer_id INTEGER,status TEXT,updated_at TEXT)');
$pdo->exec("INSERT INTO offers VALUES(1,1,'draft',NULL),(2,2,'draft',NULL),(3,1,'accepted',NULL)");
$root=sys_get_temp_dir().'/address-map-snapshot-'.bin2hex(random_bytes(5));$storage=new Storage($root);
$rawText="Name des Standortes\tPLZ\tOrt\tLand\nZentrale Müller & Söhne\t1010\tWien\tAT\nLager Süd\t8010\tGraz\tAT\nZweiter Standort\t1010\tWien\tAT\nUnbekannt\t0000\tFehlt\tAT";
$rows=(new AddressMapService())->parse($rawText);
portalCheck($rows[0]['label']==='Zentrale Müller & Söhne','Explicit optional site-name header');
foreach([[48.2085,16.3721],[47.0707,15.4395],[48.2085,16.3721]] as $i=>$point)$rows[$i]=array_merge($rows[$i],['lat'=>$point[0],'lng'=>$point[1],'status'=>'located']);
$tileLoader=static function(array $jobs):array{$tile=imagecreatetruecolor(256,256);imagefill($tile,0,0,imagecolorallocate($tile,225,235,219));imageline($tile,0,0,256,256,imagecolorallocate($tile,255,255,255));ob_start();imagepng($tile);$png=ob_get_clean();$tiles=[];foreach($jobs as $job)$tiles[implode('_',$job)]=$png;return $tiles;};
if(getenv('ADDRESS_MAP_REAL_TILES')==='1')$tileLoader=null;
function offer_setting_value(string $key,mixed $default=null):mixed{return $default;}
try{
 portalReject(fn()=>Storage::normalize([]));
 $bad=$rows;$bad[0]['lat']=91;portalReject(fn()=>Storage::normalize($bad));
 $bad=$rows;$bad[0]['lat']=null;portalReject(fn()=>Storage::normalize($bad));
 $bad=$rows;$bad[1]['line']=$bad[0]['line'];portalReject(fn()=>Storage::normalize($bad));
 portalReject(fn()=>$storage->save($pdo,999,'Test',$rows,1,$tileLoader));
 $id=$storage->save($pdo,1,'Kundenstandorte Österreich',$rows,1,$tileLoader,source:['text'=>$rawText,'default_country'=>'AT']);
 $map=$storage->find($pdo,$id);$png=file_get_contents($storage->imagePath($map));
 portalCheck($map['source']===['text'=>$rawText,'default_country'=>'AT'],'Exact original table and default country persist');
 portalReject(fn()=>$storage->save($pdo,1,'Changed source',$rows,1,$tileLoader,source:['text'=>str_replace('Wien','Graz',$rawText),'default_country'=>'AT']));
 $storedJson=$pdo->query('SELECT rows_json FROM customer_address_maps WHERE id='.$id)->fetchColumn();
 $pdo->prepare('UPDATE customer_address_maps SET rows_json=? WHERE id=?')->execute([json_encode($map['rows']),$id]);
 $legacy=$storage->find($pdo,$id);$legacyRows=(new AddressMapService())->parse($legacy['source']['text'],$legacy['source']['default_country']);
 portalCheck(count($legacyRows)===count($rows) && $legacyRows[0]['label']===$rows[0]['label'],'Existing maps reconstruct editable tables without migration');
 $pdo->prepare('UPDATE customer_address_maps SET rows_json=? WHERE id=?')->execute([$storedJson,$id]);
 $export=$storage->exportData($pdo,0,'Direkter Export',$rows,1);
 portalCheck($export['customer_name']==='Müller & Söhne','Customer selected before saving appears in direct PDF data');
 portalCheck($storage->exportData($pdo,0,'Ohne Kunde',$rows)['customer_name']==='','Unlinked export has no invented customer');
 portalCheck($storage->exportData($pdo,$id,'Ignored',[],2)['customer_id']===1,'Saved export retains authoritative stored customer');
 portalReject(fn()=>$storage->exportData($pdo,0,'Test',$rows,999));

 portalCheck(count($storage->forCustomer($pdo,1))===1 && !$storage->forCustomer($pdo,2),'Customer-scoped saved maps');
 portalCheck($map['rows'][0]['label']==='Zentrale Müller & Söhne','Unicode names survive persistence');
 $view=new \App\Views\ViewRenderer();
 $customerMapsHtml=$view->render('customers/address-maps',['id'=>1,'customerAddressMaps'=>$storage->forCustomer($pdo,1)]);
 $dom=new DOMDocument();@$dom->loadHTML($customerMapsHtml);$xpath=new DOMXPath($dom);
 portalCheck($xpath->query('//tr[@id="customer-address-map-'.$id.'"]')->length===1,'Persisted maps visible in customer document list');
 portalCheck($xpath->query('//form[@action="/system/tools/address-map/pdf"]//input[@name="map_id" and @value="'.$id.'"]')->length===1,'PDF action refers to saved map');
 portalCheck($xpath->query('//form//input[@type="hidden" and @name!="map_id"]')->length>0,'PDF action carries CSRF protection');
 portalCheck(str_contains($customerMapsHtml,'customer_id=1&amp;map_id='.$id),'Map opens with correct customer and saved version');
 $emptyHtml=$view->render('customers/address-maps',['id'=>2,'customerAddressMaps'=>$storage->forCustomer($pdo,2)]);
 portalCheck(!str_contains($emptyHtml,'customer-address-map-'.$id.'"') && str_contains($emptyHtml,'Noch keine Adresskarte'),'Other customer does not display saved map');

 portalCheck(count(Image::groups($map['rows']))===2,'Duplicate positions share numbered pin');
 $plan=(new Image())->plan($map['rows']);
 foreach($plan['points'] as $point)portalCheck($point['px']-$plan['originX']>=40 && $point['px']-$plan['originX']<=1160 && $point['py']-$plan['originY']>=40 && $point['py']-$plan['originY']<=680,'All points within export frame');
 $image=imagecreatefromstring($png);$p=$plan['points'][0];$rgb=imagecolorat($image,(int)($p['px']-$plan['originX']+7),(int)($p['py']-$plan['originY']+7));portalCheck(($rgb&0xffffff)===0x82bc21,'Real green marker pixels');
 $storage->assign($pdo,1,$id,1);$storage->assign($pdo,1,$id,1);portalCheck(count($storage->forOffer($pdo,1))===1,'Idempotent assignment');
 portalReject(fn()=>$storage->assign($pdo,2,$id,1));portalReject(fn()=>$storage->assign($pdo,3,$id,1));
 $pdo->exec("UPDATE customers SET name='Changed master data' WHERE id=1");portalCheck($storage->find($pdo,$id)['rows'][0]['label']===$rows[0]['label'],'Saved address snapshot retained');
 $storage->assign($pdo,1,$id,1,true);portalCheck(!$storage->forOffer($pdo,1),'Remove offer reference preserves customer map');
 try{(new Image())->render($rows,fn()=>[]);throw new LogicException('Missing tiles accepted');}catch(RuntimeException $e){portalCheck(str_contains($e->getMessage(),'Kartengrundlage'),'Tile failures explicit');}
 $fonts=['fontDir'=>[dirname(__DIR__).'/storage/fonts/montserrat'],'fontdata'=>['montserrat'=>['R'=>'Montserrat-Regular.ttf','B'=>'Montserrat-Bold.ttf']],'default_font'=>'montserrat'];
 $letterhead=new \Mpdf\Mpdf($fonts);$letterhead->WriteFixedPosHTML('<div style="color:#111429;font-weight:bold;font-size:16pt">WENZEL LOGISTICS · PRÜFMUSTER</div>',15,8,180,10);$letterhead->WriteFixedPosHTML('<div style="border-top:1mm solid #82bc21;color:#626b80;font-size:8pt">Briefpapier-Prüfmuster · keine Kundendaten</div>',15,281,180,10);$template=$root.'/letterhead.pdf';$letterhead->Output($template,'F');
 $pdf=new \Mpdf\Mpdf($fonts+['margin_top'=>28,'margin_bottom'=>22,'margin_left'=>15,'margin_right'=>15]);$pdf->showImageErrors=true;$pdf->SetDocTemplate($template,true);
 $storage->assign($pdo,1,$id,1);
 $pdf->WriteHTML('<p>Prüfung der Angebotsanlage</p>');
 Pdf::appendToOffer($pdo,$pdf,1,$storage);
 portalCheck($pdf->page===2,'Saved map appended as a real separate offer page');
 $long=$map;for($i=0;$i<65;$i++){$copy=$rows[0];$copy['line']=100+$i;$copy['label']='Niederlassung Müller & Söhne · Standort '.($i+1);$long['rows'][]=$copy;}
 Pdf::write($pdf,$long,$png,true);
 $bytes=$pdf->Output('','S');portalCheck(str_starts_with($bytes,'%PDF-') && $pdf->page>2,'Real PDF with map, UTF-8 legend and multipage letterhead');
 if(!empty($argv[1]))file_put_contents($argv[1],$bytes);
 portalReject(fn()=>$storage->deleteForCustomer($pdo,$id,2));
 portalReject(fn()=>$storage->deleteForCustomer($pdo,$id,1));
 portalCheck(is_file($storage->imagePath($map)) && count($storage->forOffer($pdo,1))===1,'Referenced and foreign-customer maps protected');
 $deleteId=$storage->save($pdo,1,'Zum Löschen',$rows,1,$tileLoader);$deleteMap=$storage->find($pdo,$deleteId);$deletePath=$storage->imagePath($deleteMap);
 $pdo->exec("CREATE TRIGGER map_delete_failure BEFORE DELETE ON customer_address_maps WHEN OLD.id=$deleteId BEGIN SELECT RAISE(ABORT,'simulated database failure'); END");
 $failed=false;try{$storage->deleteForCustomer($pdo,$deleteId,1);}catch(PDOException){$failed=true;}
 portalCheck($failed && is_file($deletePath) && $storage->find($pdo,$deleteId)['title']==='Zum Löschen','Failed database deletion restores staged image and row');
 portalCheck(!glob($root.'/*.delete-*'),'Rollback leaves no staged image behind');
 $pdo->exec('DROP TRIGGER map_delete_failure');
 $storage->deleteForCustomer($pdo,$deleteId,1);
 portalCheck(!is_file($deletePath) && !glob($root.'/*.delete-*'),'Unreferenced map PNG deleted');
 portalReject(fn()=>$storage->find($pdo,$deleteId));
 portalCheck(!in_array($deleteId,array_column($storage->forCustomer($pdo,1),'id')),'Deleted map and source removed from customer list');
 $editHtml=$view->render('customers/address-maps',['id'=>1,'customerAddressMaps'=>$storage->forCustomer($pdo,1),'permissions'=>['customers.edit'=>true]]);
 portalCheck(str_contains($editHtml,'action="/system/tools/address-map/delete"') && str_contains($editHtml,'name="customer_id" value="1"'),'Authorized delete control includes customer scope');
 portalCheck(!str_contains($customerMapsHtml,'action="/system/tools/address-map/delete"'),'Read-only customer view has no delete control');
 $routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
 portalCheck(str_contains($routes,"AddressMapController::class, 'delete'], 'customers.edit'"),'Delete route requires customer edit permission');

 echo "address map snapshot, isolation, offer locks, raster and PDF tests passed\n";
}finally{if(is_dir($root)){foreach(glob($root.'/*') as $file)unlink($file);rmdir($root);}}
