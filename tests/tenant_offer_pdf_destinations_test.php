<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$block=['id'=>10,'offer_id'=>7,'block_code'=>'freight.destination','title'=>'Abholung und Lieferung','sort_order'=>10,'content'=>'Die folgenden Adressen gelten für dieses Angebot.'];
$data=['destinations'=>['pickup'=>['name'=>'Lager & Versand','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien','country'=>'at'],
 'delivery'=>['label'=>'Empfänger','name'=>'Testkunde','street'=>'Beispielweg 2','zip'=>'80331','city'=>'München','country'=>'DE']],'post_content'=>'Bitte vor Anlieferung avisieren.'];
$block['data_json']=json_encode($data);$destination=$stand;$destination['content']['offer_block_instances'][]=$block;
$destination['destination_countries']=['AT'=>'Österreich','DE'=>'Deutschland'];
$html=$composer->compose($destination)['body_html'];
foreach(['Lager &amp; Versand','Teststraße 1','Deutschland','Bitte vor Anlieferung'] as $value)documentAssert(str_contains($html,$value),'Destination value missing: '.$value);
$adapter=new App\Tenancy\TenantOfferPdfDestinations();
$default=$block;$default['library_default_data_json']=json_encode($data);
documentAssert($adapter->data($default,[])['destinations']['pickup']['name']==='Lager & Versand','Captured address defaults missing');
foreach(['missing','nested','country','name','extra'] as $case){
 $bad=$destination;$raw=$data;
 if($case==='missing')unset($raw['destinations']['delivery']);
 if($case==='nested')$raw['destinations']['pickup']['street']=['nested'];
 if($case==='country')$raw['destinations']['pickup']['country']='invalid';
 if($case==='name')unset($bad['destination_countries']['AT']);
 if($case==='extra')$raw['destinations']['other']=['street'=>'Hidden'];
 $bad['content']['offer_block_instances'][4]['data_json']=json_encode($raw);
 try{$renderer->render($sign($bad));throw new RuntimeException('Invalid destination accepted: '.$case);}catch(DomainException){}
}
// Snapshot country names require a transaction and do not change after subsequent edits.
$countryDb=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$countryDb->exec("CREATE TABLE freight_countries(country_code TEXT,name TEXT);INSERT INTO freight_countries VALUES('AT','Österreich'),('DE','Deutschland'),('FR','Not used')");
$service=new App\Tenancy\TenantOfferPdfCountries($countryDb);
try{$service->capture(['blocks'=>[$block]]);throw new RuntimeException('Missing transaction accepted');}catch(LogicException){}
$emptyData=$default;$emptyData['data_json']='';
$countryDb->beginTransaction();documentAssert($service->capture(['blocks'=>[$emptyData]])===$destination['destination_countries'],'Country capture ignored template with empty instance JSON');$countryDb->rollBack();
$countryDb->beginTransaction();$countries=$service->capture(['blocks'=>[$block]]);$countryDb->commit();
documentAssert($countries===$destination['destination_countries'],'Country capture includes wrong countries');
$countryDb->exec("UPDATE freight_countries SET name='Changed' WHERE country_code='AT'");
documentAssert($countries['AT']==='Österreich','Captured country changed retrospectively');
$countryDb->exec("DELETE FROM freight_countries WHERE country_code='DE'");$countryDb->beginTransaction();
try{$service->capture(['blocks'=>[$block]]);throw new RuntimeException('Missing country accepted');}catch(DomainException){}finally{$countryDb->rollBack();}
$pdf=$renderer->render($sign($destination));documentAssert($guard->calls===0,'Destination render queried live data');
// 27.11.2026 (alle Mandanten): Destinations-Symbole aus dem Design (eigener Wert vor Grundwert) statt Ersatzpfeil.
$svgPick='<svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#1f1f1f"><path d="M200-120v-720h280v80H200v560h280v80z"/></svg>';
$svgOwn='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#82BC21"/></svg>';
documentAssert(str_contains($html,'↗')&&str_contains($html,'↘'),'Ohne erfasste Symbole fehlt das bisherige Ersatzzeichen');
$iconDb=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$iconDb->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,name TEXT);INSERT INTO app_tenants VALUES(1,'A'),(2,'B')");
$iconDb->exec("CREATE TABLE tenant_design_parameter_profiles(scope_id INTEGER PRIMARY KEY,values_json TEXT)");
$iconDb->exec("CREATE TABLE tenant_brand_media(scope_id INTEGER,sha256 TEXT,mime_type TEXT,file_name TEXT,contents BLOB)");
$iconDb->exec("CREATE TABLE tenant_brand_media_legacy_assignment(id INTEGER PRIMARY KEY)");
$iconDb->exec("CREATE TABLE tenant_design_parameter_assets(sha256 TEXT,mime_type TEXT,file_name TEXT,contents BLOB)");
$shaPick=hash('sha256',$svgPick);$shaOwn=hash('sha256',$svgOwn);
$insert=$iconDb->prepare('INSERT INTO tenant_brand_media VALUES(?,?,?,?,?)');
$insert->execute([0,$shaPick,'image/svg+xml','pick.svg',$svgPick]);$insert->execute([1,$shaOwn,'image/svg+xml','own.svg',$svgOwn]);
$iconDb->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)')->execute([0,json_encode(['asset:pdf_destination_pickup_icon_asset'=>$shaPick,'asset:pdf_destination_delivery_icon_asset'=>$shaPick])]);
$iconDb->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)')->execute([1,json_encode(['asset:pdf_destination_delivery_icon_asset'=>$shaOwn])]);
putenv('TENANT_DESIGN_PARAMETERS=1');
$icons=new App\Tenancy\TenantOfferPdfDestinationIcons();$structure=['blocks'=>[$block]];
try{$icons->capture($iconDb,1,$structure);throw new RuntimeException('Icon capture without transaction');}catch(LogicException){}
$iconDb->beginTransaction();
$own=$icons->capture($iconDb,1,$structure);$inherited=$icons->capture($iconDb,2,$structure);$none=$icons->capture($iconDb,1,['blocks'=>[]]);
$iconDb->rollBack();
documentAssert($none===null,'Symbole ohne Destinationsbaustein erfasst');
documentAssert(base64_decode($own['icons']['delivery']['content_base64'])!==base64_decode($own['icons']['pickup']['content_base64']),'Eigenes Mandantensymbol nicht vor Grundwert');
documentAssert($inherited['icons']['delivery']['sha256']===$inherited['icons']['pickup']['sha256'],'Grundwert-Symbol nicht geerbt');
$withIcons=$destination;$withIcons['destination_icons']=$own;
$iconHtml=$composer->compose($withIcons)['body_html'];
documentAssert(substr_count($iconHtml,'src="data:image/svg+xml;base64,')===2&&!str_contains($iconHtml,'↗')&&!str_contains($iconHtml,'↘'),'Erfasste Destinations-Symbole nicht ausgegeben');
$foreignIcons=$withIcons;$foreignIcons['destination_icons']['tenant_id']=2;
try{$composer->compose($foreignIcons);throw new RuntimeException('Fremde Symbole akzeptiert');}catch(DomainException){}
$tampered=$withIcons;$tampered['destination_icons']['icons']['pickup']['content_base64']=base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.invalid/x.png"/></svg>');
try{$composer->compose($tampered);throw new RuntimeException('Veränderte Symbole akzeptiert');}catch(DomainException){}
$iconPdf=$renderer->render($sign($withIcons));documentAssert(str_starts_with($iconPdf,'%PDF-'),'PDF mit Destinations-Symbolen fehlgeschlagen');
if($path=getenv('TENANT_DESTINATION_ICON_TEST_PDF'))file_put_contents($path,$iconPdf);
if($path=getenv('TENANT_DESTINATION_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured destinations: both addresses, country capture, defaults, escaping, invalid data and zero live render reads passed.\n";
