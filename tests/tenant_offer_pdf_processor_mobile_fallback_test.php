<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_contact_variables_test.php';

$mobileStand=$fixture;
$mobileStand['content']['offer_contact_assignments']=[];
$mobileStand['parties']['internal_contacts'][18]=['id'=>18,'tenant_id'=>1,'name'=>'Processor Test','phone'=>'+43 316 888','mobile'=>'+43 664 999'];
$mobileStand['content']['offer_contact_assignments'][]=['offer_id'=>7,'tenant_id'=>1,'contact_id'=>18,'assignment_role'=>'processor','show_on_pdf'=>0];
$token='{mandant_innendienst_mobil}';
$resolved=$variables->values($mobileStand);
documentAssert($resolved['mandant_innendienst_mobil']==='+43 664 999','Explicit processor mobile missing');
documentAssert($resolved['mandant_innendienst_telefon']==='+43 316 888','Existing phone changed');
foreach(['mandant','wenzel'] as $prefix)foreach([1,2] as $braces) {
    $alias=str_repeat('{',$braces).$prefix.'_innendienst_mobil'.str_repeat('}',$braces);
    documentAssert($text->render($alias,$mobileStand)==='+43 664 999','PDF alias missing: '.$alias);
}
$emptyMobile=$mobileStand;$emptyMobile['parties']['internal_contacts'][18]['mobile']='';
foreach(['',null,'   '] as $missing) {
    $emptyMobile['parties']['internal_contacts'][18]['mobile']=$missing;
    documentAssert($text->render($token,$emptyMobile)==='+43 316 888','Empty mobile did not fall back to phone');
}
unset($emptyMobile['parties']['internal_contacts'][18]['mobile']);
documentAssert($text->render($token,$emptyMobile)==='+43 316 888','Missing mobile field did not fall back');
$emptyMobile['parties']['internal_contacts'][18]['phone']='';
documentAssert($text->render($token,$emptyMobile)==='','Both numbers empty must stay empty');
$unsafe=$mobileStand;$unsafe['parties']['internal_contacts'][18]['mobile']='<script>alert(1)</script> & Test';
$html=$text->render(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$token]]]]),$unsafe);
documentAssert(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'PDF mobile injects HTML');
$unsafe['parties']['internal_contacts'][18]['phone']=$unsafe['parties']['internal_contacts'][18]['mobile'];
$unsafe['parties']['internal_contacts'][18]['mobile']='';
$html=$text->render(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$token]]]]),$unsafe);
documentAssert(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'PDF fallback phone injects HTML');
documentAssert($variables->values($fixture)['mandant_innendienst_mobil']==='+43 111 222','Processor fallback changed');
documentAssert($variables->values($stand)['mandant_innendienst_mobil']==='','Absent contacts inherited mobile');
$foreign=$mobileStand;$foreign['parties']['internal_contacts'][18]['tenant_id']=2;
try{$variables->values($foreign);throw new RuntimeException('Foreign processor mobile accepted');}catch(DomainException){}
$second=$mobileStand;$second['parties']['internal_contacts'][18]['mobile']='+49 111 222';
$second['tenant_id']=2;$second['design']['tenant_id']=2;$second['content']['offer']['tenant_id']=2;
foreach($second['parties']['internal_contacts'] as &$contact)$contact['tenant_id']=2;unset($contact);
foreach($second['content']['offer_contact_assignments'] as &$assignment)$assignment['tenant_id']=2;unset($assignment);
documentAssert($variables->values($second)['mandant_innendienst_mobil']==='+49 111 222','Second tenant missing');
documentAssert($variables->values($mobileStand)['mandant_innendienst_mobil']==='+43 664 999','Tenant values leaked');
$mobileStand['parties']['internal_contacts'][18]['mobile']='';
$mobileStand['content']['offer_block_instances'][0]['content']='Mobil: '.$token;
$pdf=$renderer->render($sign($mobileStand));
documentAssert(str_starts_with($pdf,'%PDF-'),'Mobile PDF generation failed');
if($path=getenv('PROCESSOR_MOBILE_PDF'))file_put_contents($path,$pdf);
documentAssert($guard->calls===0,'Mobile variable performed live reads');
echo "Captured processor mobile fallback: aliases, explicit contact, empty values, role fallback, escaping, two tenants, foreign rejection and real PDF without live reads passed.\n";
