<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
// Synthetic schematic, no external tiles or geocoding.
$image=imagecreatetruecolor(900,450);$background=imagecolorallocate($image,240,243,246);imagefill($image,0,0,$background);
$road=imagecolorallocate($image,190,201,212);$point=imagecolorallocate($image,35,82,130);
imageline($image,100,350,800,80,$road);imagefilledellipse($image,450,215,36,36,$point);
imagestring($image,5,446,207,'1',$background);imagestring($image,5,25,25,'SYNTHETISCHE TESTKARTE',$point);
ob_start();imagepng($image);$png=ob_get_clean();unset($image);
$map=['id'=>12,'tenant_id'=>1,'customer_id'=>9,'title'=>'Standorte <Test>',
 'rows'=>[['line'=>1,'label'=>'Lager & Versand','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.3],
 ['line'=>2,'label'=>'Ungeklärter Standort','street'=>'','zip'=>'','city'=>'Unbekannt','country_code'=>'AT','status'=>'not_found','message'=>'Bitte prüfen']],
 'image'=>['mime_type'=>'image/png','size'=>strlen($png),'sha256'=>hash('sha256',$png),'content_base64'=>base64_encode($png)]];
$mapped=$stand;$mapped['assets']['maps']=[$map];
$adapter=new App\Tenancy\TenantOfferPdfMapPages();$prepared=$adapter->prepare($mapped);
documentAssert($prepared[0]['png']===$png&&$prepared[0]['map']['customer_name']==='Synthetischer Kunde','Captured map data lost');
$pdf=$renderer->render($sign($mapped));
documentAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf))===$pages+1,'Map did not start on its own page');
$second=$map;$second['id']=13;$mapped['assets']['maps'][]=$second;
$two=$renderer->render($sign($mapped));
documentAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($two))===$pages+2,'Second map page missing');
foreach(['tenant','customer','duplicate','hash','size','mime','png','truncated','rows'] as $case){
 $bad=$stand;$broken=$map;
 if($case==='tenant')$broken['tenant_id']=2;
 if($case==='customer')$broken['customer_id']=10;
 if($case==='hash')$broken['image']['sha256']=str_repeat('0',64);
 if($case==='size')$broken['image']['size']++;
 if($case==='mime')$broken['image']['mime_type']='image/jpeg';
 if($case==='png'){$broken['image']['content_base64']=base64_encode('bad');$broken['image']['size']=3;$broken['image']['sha256']=hash('sha256','bad');}
 if($case==='truncated'){$cut=substr($png,0,40);$broken['image']['content_base64']=base64_encode($cut);$broken['image']['size']=strlen($cut);$broken['image']['sha256']=hash('sha256',$cut);}
 if($case==='rows')$broken['rows']=[];
 $bad['assets']['maps']=$case==='duplicate'?[$broken,$broken]:[$broken];
 try{$renderer->render($sign($bad));throw new RuntimeException('Invalid map accepted: '.$case);}catch(DomainException){}
}
$html=(new App\Views\ViewRenderer())->render('tools/address-map-pdf',['map'=>$prepared[0]['map'],'numbers'=>[1=>1],'showMap'=>true,'image'=>'var:test','width'=>180,'colors'=>['dark'=>'#123456','surface'=>'#FEDCBA']]);
documentAssert(str_contains($html,'#123456')&&str_contains($html,'#FEDCBA')&&str_contains($html,'Standorte &lt;Test&gt;')&&str_contains($html,'Lager &amp; Versand'),'Map theme or escaping lost');
// Long legends continue onto further pages without dropping rows.
$long=$stand;$longMap=$map;
for($i=3;$i<=120;$i++){$row=$map['rows'][0];$row['line']=$i;$row['label']='Standort '.$i;$longMap['rows'][]=$row;}
$long['assets']['maps']=[$longMap];$longPdf=$renderer->render($sign($long));
documentAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($longPdf))>$pages+1,'Long legend did not paginate');
$portrait=imagecreatetruecolor(450,900);imagefill($portrait,0,0,imagecolorallocate($portrait,225,235,219));
ob_start();imagepng($portrait);$portraitPng=ob_get_clean();unset($portrait);
$tall=$stand;$tallMap=$map;$tallMap['image']=['mime_type'=>'image/png','size'=>strlen($portraitPng),'sha256'=>hash('sha256',$portraitPng),'content_base64'=>base64_encode($portraitPng)];
$tall['assets']['maps']=[$tallMap];
documentAssert((float)$adapter->prepare($tall)[0]['width_mm']===65.0,'Portrait image height not bounded');
$tallPdf=$renderer->render($sign($tall));
documentAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($tallPdf))===$pages+1,'Portrait map overflows page');
documentAssert($guard->calls===0,'Map rendering performed database reads');
if($path=getenv('TENANT_MAP_PAGES_TEST_PDF')){file_put_contents($path,$pdf);file_put_contents($path.'.long.pdf',$longPdf);file_put_contents($path.'.portrait.pdf',$tallPdf);}
echo "Captured map pages: tenant/customer identity, PNG integrity, multiple attachments, long legends and zero database reads passed.\n";
