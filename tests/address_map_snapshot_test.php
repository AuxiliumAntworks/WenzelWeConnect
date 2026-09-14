<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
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
$rows=(new AddressMapService())->parse("Name des Standortes\tPLZ\tOrt\tLand\nZentrale Müller & Söhne\t1010\tWien\tAT\nLager Süd\t8010\tGraz\tAT\nZweiter Standort\t1010\tWien\tAT\nUnbekannt\t0000\tFehlt\tAT");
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
 $id=$storage->save($pdo,1,'Kundenstandorte Österreich',$rows,1,$tileLoader);
 $map=$storage->find($pdo,$id);$png=file_get_contents($storage->imagePath($map));
 portalCheck(count($storage->forCustomer($pdo,1))===1 && !$storage->forCustomer($pdo,2),'Customer-scoped saved maps');
 portalCheck($map['rows'][0]['label']==='Zentrale Müller & Söhne','Unicode names survive persistence');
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
 echo "address map snapshot, isolation, offer locks, raster and PDF tests passed\n";
}finally{if(is_dir($root)){foreach(glob($root.'/*') as $file)unlink($file);rmdir($root);}}
