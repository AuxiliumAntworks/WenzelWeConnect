<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_signature_test.php';
$token='{mandant_aussendienst_unterschrift:120}';
$text=new App\Tenancy\TenantOfferPdfText();
$inline=$text->render('Vorher '.$token.' nachher',$signed);
documentAssert(str_contains($inline,'width:120mm')&&str_contains($inline,'data:image/svg+xml;base64,'),'Captured graphic missing');
documentAssert(!str_contains($inline,'Testperson &amp; Team')&&!str_contains($inline,'Mit freundlichen'),'Captured variable includes text');
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'A']],['type'=>'paragraph','data'=>['text'=>$token]],['type'=>'paragraph','data'=>['text'=>'B']]]]);
$absent=$signed;$absent['assets']['images']['contacts'][17]['signature']=null;
documentAssert($text->render($editor,$absent)==='<p>A</p><p>B</p>','Missing graphic leaves paragraph');
documentAssert($text->render("A\n$token\nB",$absent)==="A<br />\nB",'Missing graphic leaves line');
$none=$signed;$none['parties']['internal_contacts']=[];$none['content']['offer_contact_assignments']=[];
documentAssert($text->render($token,$none)==='','Missing assignment must be empty');
foreach(['hash','missing','foreign_offer','foreign_contact','foreign_assignment','external'] as $case){
 $bad=$signed;
 if($case==='hash')$bad['assets']['images']['contacts'][17]['signature']['sha256']='bad';
 if($case==='missing')unset($bad['assets']['images']['contacts'][17]['signature']);
 if($case==='foreign_offer')$bad['content']['offer_contact_assignments'][0]['offer_id']=123;
 if($case==='foreign_contact')$bad['parties']['internal_contacts'][17]['tenant_id']=2;
 if($case==='foreign_assignment')$bad['content']['offer_contact_assignments'][0]['tenant_id']=2;
 if($case==='external'){
  $raw='<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.invalid/tracker"/></svg>';
  $bad['assets']['images']['contacts'][17]['signature']=['mime_type'=>'image/svg+xml','content_base64'=>base64_encode($raw),'size'=>strlen($raw),'sha256'=>hash('sha256',$raw)];
 }
 try{$text->render($token,$bad);throw new RuntimeException('Invalid image allowed: '.$case);}catch(DomainException){}
}
$signed['content']['offer_block_instances'][0]['content']=$editor;
$pdf=$renderer->render($sign($signed));
documentAssert(str_starts_with($pdf,'%PDF-'),'Captured PDF generation failed');
if($out=getenv('SIGNATURE_IMAGE_PDF'))file_put_contents($out,$pdf);
documentAssert($guard->calls===0,'Graphic caused live database reads');
echo "Captured graphic-only variable: PDF, absence, integrity, tenant provenance, zero live reads passed\n";
