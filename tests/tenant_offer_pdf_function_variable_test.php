<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_contact_variables_test.php';

$functionStand=$signed;
$functionStand['parties']['internal_contacts'][17]['function_title']='Vertrieb Innendienst';
$functionStand['parties']['internal_contacts'][17]['role_title']='Old internal function';
$functionStand['parties']['internal_contacts'][18]=['id'=>18,'tenant_id'=>1,'name'=>'Testperson Vertrieb','function_title'=>'Sales Manager','role_title'=>'','email'=>'sales@example.invalid','mobile'=>'+43 000 000'];
$functionStand['content']['offer_contact_assignments'][]=['offer_id'=>7,'tenant_id'=>1,'contact_id'=>18,'assignment_role'=>'sales','show_on_pdf'=>0];
$functionValues=$variables->values($functionStand);
foreach (['mandant','wenzel'] as $prefix) {
    documentAssert($functionValues[$prefix.'_aussendienst_funktion']==='Sales Manager','Captured sales function lost');
    documentAssert($functionValues[$prefix.'_innendienst_funktion']==='Vertrieb Innendienst','Captured processor function lost');
}
$functionContent=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{mandant_aussendienst_name}<br>{mandant_aussendienst_funktion}<br>{mandant_aussendienst_email}']]]]);
$html=$text->render($functionContent,$functionStand);
documentAssert(str_contains($html,'Testperson Vertrieb<br>Sales Manager<br>sales@example.invalid'),'Function missing from actual editor output');
$functionStand['content']['offer_block_instances'][0]['content']=$functionContent;
$functionPdf=$renderer->render($sign($functionStand));
if($path=getenv('FUNCTION_VARIABLE_TEST_PDF'))file_put_contents($path,$functionPdf);
$unsafe=$functionStand;
$unsafe['parties']['internal_contacts'][18]['function_title']='<script>alert(1)</script> & Vertrieb';
$safe=$text->render($functionContent,$unsafe);
documentAssert(!str_contains($safe,'<script>')&&str_contains($safe,'&lt;script&gt;'),'Function variable creates active HTML');
$foreign=$functionStand;$foreign['parties']['internal_contacts'][18]['tenant_id']=2;
try{$variables->values($foreign);throw new RuntimeException('Foreign function accepted');}catch(DomainException){}
$second=$functionStand;$second['tenant_id']=2;$second['content']['offer']['tenant_id']=2;$second['design']['tenant_id']=2;
foreach($second['parties']['internal_contacts'] as &$person)$person['tenant_id']=2;unset($person);
foreach($second['content']['offer_contact_assignments'] as &$assignment)$assignment['tenant_id']=2;unset($assignment);
$second['parties']['internal_contacts'][18]['function_title']='Second tenant function';
documentAssert($variables->values($second)['mandant_aussendienst_funktion']==='Second tenant function','Second tenant function lost');
documentAssert($variables->values($functionStand)['mandant_aussendienst_funktion']==='Sales Manager','Function leaked across tenants');
documentAssert($guard->calls===0,'Function resolution queried a live database');
echo "Captured function variables: hidden sales contact, both roles, aliases, real editor/PDF output, escaping, two tenants and zero live reads passed.\n";
