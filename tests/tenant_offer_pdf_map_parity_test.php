<?php
declare(strict_types=1);
$mapVariant=$argv[2]??'landscape';
$argv[2]='standard';
require __DIR__.'/tenant_offer_pdf_composite_parity_test.php';
contactRoleAssert(in_array($mapVariant,['landscape','square','portrait','multiple','long','theme'],true),'Unknown map fixture');
// This fixture is local-only and uses schematic images, never external map tiles.
$test['design']['values']['color_background_dark']='#894511';
$test['design']['values']['color_surface']='#E8E1D5';
$dimensions=match($mapVariant){'square'=>[600,600],'portrait'=>[450,900],default=>[900,450]};
$mapImage=imagecreatetruecolor(...$dimensions);
$bg=imagecolorallocate($mapImage,240,243,246);imagefill($mapImage,0,0,$bg);
$ink=imagecolorallocate($mapImage,35,82,130);$road=imagecolorallocate($mapImage,150,170,190);
imageline($mapImage,20,50,$dimensions[0]-20,$dimensions[1]-50,$road);
imagefilledellipse($mapImage,100,100,36,36,$ink);imagestring($mapImage,5,96,92,'1',$bg);
imagestring($mapImage,5,20,20,'SYNTHETISCHE TESTKARTE',$ink);
ob_start();imagepng($mapImage);$mapPng=ob_get_clean();unset($mapImage);
$mapRows=[['line'=>1,'label'=>'Lager & Versand','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.3],
 ['line'=>2,'label'=>'Zweiter Standort gleicher Punkt','street'=>'Teststraße 2','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.3],
 ['line'=>3,'label'=>'Nicht eingezeichnet <Test>','street'=>'','zip'=>'','city'=>'Unbekannt','country_code'=>'AT','status'=>'not_found','message'=>'Bitte prüfen']];
if($mapVariant==='long')for($i=4;$i<=120;$i++){$r=$mapRows[0];$r['line']=$i;$r['label']='Standort '.$i.' mit einer langen Standortbezeichnung';$mapRows[]=$r;}
$mapRows=App\Services\AddressMapSnapshotService::normalize($mapRows);
$contactPdo->query('ALTER TABLE customers ADD COLUMN name TEXT');
$contactPdo->prepare('UPDATE customers SET name=? WHERE id=10')->execute([$offer['customer_name']]);
$contactPdo->exec('CREATE TABLE customer_address_maps(id INTEGER PRIMARY KEY,tenant_id INTEGER,customer_id INTEGER,title TEXT,rows_json TEXT,image_name TEXT)');
$contactPdo->exec('CREATE TABLE offer_address_maps(offer_id INTEGER,map_id INTEGER,created_at TEXT)');
$mapRoot=dirname(__DIR__).'/storage/customer_address_maps';
if(!is_dir($mapRoot))mkdir($mapRoot,0700,true);
$mapName=bin2hex(random_bytes(24)).'.png';$mapPath=$mapRoot.'/'.$mapName;
file_put_contents($mapPath,$mapPng);
register_shutdown_function(static function()use($mapPath){if(is_file($mapPath))unlink($mapPath);});
$maps=[];
// Reverse IDs deliberately: attachment creation order wins over map IDs.
foreach($mapVariant==='multiple'?[22,11]:[22] as $i=>$id){
 $mapTitle='Standorte '.($i+1).' <Prüfung>';
 $contactPdo->prepare('INSERT INTO customer_address_maps VALUES(?,7,10,?,?,?)')->execute([$id,$mapTitle,json_encode(['rows'=>$mapRows]),$mapName]);
 $contactPdo->prepare('INSERT INTO offer_address_maps VALUES(10,?,?)')->execute([$id,'2026-09-05 12:00:0'.$i]);
 $maps[]=['id'=>$id,'tenant_id'=>7,'customer_id'=>10,'title'=>$mapTitle,'rows'=>$mapRows,'image'=>['mime_type'=>'image/png','size'=>strlen($mapPng),'sha256'=>hash('sha256',$mapPng),'content_base64'=>base64_encode($mapPng)]];
}
$test['assets']['maps']=$maps;
$test['parties']['customer']=['id'=>10,'name'=>$offer['customer_name']];
$prepared=(new App\Tenancy\TenantOfferPdfMapPages())->prepare($test);
$stored=(new App\Services\AddressMapSnapshotService())->forOffer($contactPdo,10);
contactRoleAssert(array_column($prepared,'map')!==[] && array_column($stored,'id')===array_column($maps,'id'),'Map attachment order changed');
// A complete document through the existing reader/writer, not a hand-built reference page.
$reference=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,$letterheadPath,null);
unset($test['sha256']);$test['sha256']=hash('sha256',json_encode($test,JSON_THROW_ON_ERROR));
$before=$contactPdo->queryCount;
$candidate=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-map-parity'))->render($test);
contactRoleAssert($contactPdo->queryCount===$before,'Map document rendering queried live business data');
if($output)foreach(['legacy'=>$reference,'tenant'=>$candidate] as $kind=>$bytes)file_put_contents($output.'/maps-'.$mapVariant.'-'.$kind.'.pdf',$bytes);
$readPages=static function(string $bytes):int{$r=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-map-reader']);return $r->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($bytes));};
contactRoleAssert($readPages($reference)===$readPages($candidate),'Full document page count differs');
contactRoleAssert($prepared[0]['width_mm']===180.0,'Wenzel map is reduced from existing width');
// Capture actual arguments to the existing common writer; all map HTML must match.
$probe=new class(['tempDir'=>sys_get_temp_dir().'/weconnect-map-probe']) extends Mpdf\Mpdf {
 public array $htmlParts=[];
 public function WriteHTML($html,$mode=0,$init=true,$close=true){$this->htmlParts[]=$html;}
};
foreach($stored as $m)App\Services\AddressMapPdfService::write($probe,$m,$mapPng);
$oldParts=$probe->htmlParts;$probe->htmlParts=[];
foreach($prepared as $m)App\Services\AddressMapPdfService::write($probe,$m['map'],$m['png'],true,$m['width_mm'],$m['colors']??['dark'=>$test['design']['values']['color_background_dark'],'surface'=>$test['design']['values']['color_surface']]);
contactRoleAssert($oldParts===$probe->htmlParts,'Map HTML/colors differ from existing offer');
// A branch recipient changes the cover, never the saved map's company heading.
$branch=$test;$branch['parties']['recipient']['name']='Abweichende Niederlassung';
$branch['content']['offer']['customer_address_id']=99;
$branchPrepared=(new App\Tenancy\TenantOfferPdfMapPages())->prepare($branch);
contactRoleAssert($branchPrepared[0]['map']['customer_name']===$stored[0]['customer_name'],'Map heading uses branch recipient instead of map customer');
$invalidCustomer=$branch;$invalidCustomer['parties']['customer']['id']=999;
try{(new App\Tenancy\TenantOfferPdfMapPages())->prepare($invalidCustomer);throw new RuntimeException('Foreign map customer heading accepted');}catch(DomainException){}
unset($branch['parties']['customer']);
try{(new App\Tenancy\TenantOfferPdfMapPages())->prepare($branch);throw new RuntimeException('Branch heading silently substituted');}catch(DomainException){}
// Tenant design remains authoritative outside Wenzel, including portrait bounding.
$other=$test;unset($other['sha256']);$other['tenant_id']=9;$other['content']['offer']['tenant_id']=9;$other['design']['tenant_id']=9;$other['pdf_settings']=['tenant_id'=>9,'source'=>'tenant_design'];
foreach($other['assets']['maps'] as &$m)$m['tenant_id']=9;unset($m);
$otherPrepared=(new App\Tenancy\TenantOfferPdfMapPages())->prepare($other);
contactRoleAssert($otherPrepared[0]['width_mm']===min(180,130*$dimensions[0]/$dimensions[1]),'Other tenant geometry changed');
contactRoleAssert($otherPrepared[0]['colors']===['dark'=>'#894511','surface'=>'#E8E1D5'],'Other tenant design lost');
echo 'PASS complete map document '.$case.'/'.$mapVariant.': attachment order, existing map HTML/geometry, tenant design and no live render reads.'.PHP_EOL;
