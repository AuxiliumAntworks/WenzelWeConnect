<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_signature_test.php';

$fixture=$signed;
$fixture['parties']['internal_contacts'][17] += ['tenant_id'=>1,'first_name'=>'Ada','last_name'=>'Muster','salutation'=>'frau','role_title'=>'Kundenbetreuung','phone'=>'','mobile'=>'+43 111 222','email'=>'ada@example.invalid'];
$variables=new App\Tenancy\TenantOfferPdfContactVariables();
$values=$variables->values($fixture);
documentAssert($values['mandant_innendienst_telefon']==='+43 111 222','Mobile fallback missing');
documentAssert($values['mandant_aussendienst_anrede']==='Frau'&&$values['mandant_aussendienst_vorname']==='Ada'&&$values['mandant_aussendienst_nachname']==='Muster','Sales fallback/details lost');
foreach($values as $key=>$value)if(str_starts_with($key,'mandant'))documentAssert($values['wenzel'.substr($key,7)]===$value,'Old alias mismatch');
$text=new App\Tenancy\TenantOfferPdfText();
$content='{mandant_innendienst_telefon}|{{mandant_aussendienst_vorname}}|{wenzel_innendienst_telefon}';
$tableHtml=$text->render($content,$fixture);
$dom=new DOMDocument();@$dom->loadHTML($tableHtml);$cells=(new DOMXPath($dom))->query('//td');
documentAssert(array_map(static fn($cell)=>trim($cell->textContent),iterator_to_array($cells))===['+43 111 222','Ada','+43 111 222'],'Contact variable values lost in existing mini-table layout');
documentAssert($text->render(str_replace('|',' / ',$content),$fixture)==='+43 111 222 / Ada / +43 111 222','Plain variable replacement failed');
$fixture['parties']['internal_contacts'][17]['name']='<script>alert(1)</script> & Test';
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{mandant_innendienst_name}']]]]);
$safe=$text->render($editor,$fixture);
documentAssert(!str_contains($safe,'<script>')&&str_contains($safe,'&lt;script&gt;'),'Contact value creates HTML');
$other=$fixture;$other['tenant_id']=2;$other['content']['offer']['tenant_id']=2;$other['design']['tenant_id']=2;
$other['parties']['internal_contacts'][17]['tenant_id']=2;$other['parties']['internal_contacts'][17]['mobile']='+49 333';
documentAssert($variables->values($other)['mandant_innendienst_telefon']==='+49 333','Second tenant value lost');
documentAssert($variables->values($fixture)['mandant_innendienst_telefon']==='+43 111 222','Tenant values cached across contexts');
foreach(['tenant','offer','missing'] as $case){
    $bad=$fixture;
    if($case==='tenant')$bad['parties']['internal_contacts'][17]['tenant_id']=2;
    if($case==='offer')$bad['content']['offer_contact_assignments'][0]['offer_id']=88;
    if($case==='missing')unset($bad['parties']['internal_contacts'][17]);
    try{$variables->values($bad);throw new RuntimeException('Invalid contact accepted: '.$case);}catch(DomainException){}
}
$empty=$stand;documentAssert($variables->values($empty)['mandant_innendienst_telefon']==='','Empty context inherited a contact');
foreach(['{mandant.signature}','{mandant_signatur}','{{mandant_signature}}','{mandant_signatur_innendienst}','{{mandant.signature.processor}}','{mandant_aussendienst_signatur}','{{mandant.signatur.aussendienst}}'] as $token){
    documentAssert($rich->render($token,$signed)===$rich->render(str_replace('mandant','wenzel',$token),$signed),'New PDF signature layout differs');
}
$fixture['parties']['internal_contacts'][17]['name']='Ada Muster';
$fixture['content']['offer_block_instances'][0]['content']="{mandant_innendienst_name}\n{mandant_innendienst_telefon}\n{mandant_signatur_innendienst}";
$pdf=$renderer->render($sign($fixture));
if($path=getenv('TENANT_CONTACT_VARIABLES_TEST_PDF'))file_put_contents($path,$pdf);
documentAssert($guard->calls===0,'Captured contact variables performed live queries');
echo "Captured contact variables: two tenants, invalid references, aliases, mobile/sales fallback, escaping, PDF signatures and zero live reads passed.\n";
