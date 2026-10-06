<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_contact_group_parity_test.php';
require __DIR__.'/support/tenant_offer_pdf_list_fixture.php';
// Compare the narrow pure projection with the existing normalizer, including library defaults.
foreach([
 [],['booking_headline'=>'Aufträge','booking_intro_text'=>'<p>Test</p>','booking_footer_text'=>'Ende'],
 ['booking_headline'=>'','booking_intro_text'=>null,'contact_output_roles'=>['sales'=>0]]
] as $raw){
 $block=$children[2];$block['data_json']=json_encode($raw);$block['library_default_data_json']=json_encode(['booking_headline'=>'Bestandsüberschrift','booking_intro_text'=>'Bestandseinleitung','booking_footer_text'=>'Bestandsende']);
 $old=App\Services\OfferBlockDataService::effectiveInstanceData($block);$pure=App\Services\OfferContactBlockService::pdfData($block);
 foreach(['booking_headline','booking_intro_text','booking_footer_text','placeholder_source'] as $key)contactRoleAssert($pure[$key]===$old[$key],'Contact projection differs: '.$key);
 contactRoleAssert(!isset($pure['contact_output_roles'])&&!isset($old['contact_output_roles']),'Raw block role behavior changed');
}
$list=json_encode(['blocks'=>[['type'=>'list','data'=>['items'=>['Erster Punkt','Zweiter Punkt']]]]]);
$iconStand=$test;$fixture=listIconTestFixture($iconStand,$list);$test['list_icon']=$iconStand['list_icon'];
$test['content']['offer_block_instances'][3]['library_default_data_json']=json_encode(['booking_intro_text'=>$list]);
$test['structure']=(new App\Tenancy\TenantOfferPdfStructure())->build($test);
$readIcon=static function(array $input)use($fixture){$fixture['pdo']->beginTransaction();try{return(new App\Tenancy\TenantOfferPdfListIcon())->capture($fixture['pdo'],$input,$fixture['root']);}finally{$fixture['pdo']->rollBack();}};
contactRoleAssert($readIcon($test)!==null,'Inherited booking intro list icon not captured');
$notes=$test;$notes['structure']['blocks']=[];$notes['contact_presentation']['default']['booking'][0]['note']=$list;
contactRoleAssert($readIcon($notes)!==null,'Booking note list icon not captured');
$before=$contactPdo->queryCount;$prepared=(new App\Tenancy\TenantOfferPdfContactOutput())->prepare($test,$test['structure']['blocks']);
$html=(new App\Tenancy\TenantOfferPdfContactOutput())->block($prepared['blocks'][3]);
contactRoleAssert($contactPdo->queryCount===$before,'Contact output queried live state');
contactRoleAssert(str_contains($html,'height:3.20mm')&&str_contains($html,'data:image/svg+xml;base64,'),'Existing booking icon size/source changed');
foreach(['<img src="https://example.test/x">','<script>alert(1)</script>','<a href="javascript:alert(1)">Bad</a>','<div style="background:url(https://example.test/x)">Bad</div>'] as $bad){
 $input=$test;$input['content']['offer_block_instances'][3]['data_json']=json_encode(['booking_intro_text'=>$bad]);$input['structure']=(new App\Tenancy\TenantOfferPdfStructure())->build($input);
 try{(new App\Tenancy\TenantOfferPdfContactOutput())->prepare($input,$input['structure']['blocks']);throw new RuntimeException('Uncaptured active booking content accepted');}catch(DomainException){}
}
$missing=$test;unset($missing['list_icon']);
try{(new App\Tenancy\TenantOfferPdfContactOutput())->prepare($missing,$missing['structure']['blocks']);throw new RuntimeException('Missing list icon silently replaced');}catch(DomainException){}
echo 'PASS contact output: pure/default projection; inherited booking list and note capture; 3.2-mm symbol; no live render reads; unsafe/uncaptured content rejected.'.PHP_EOL;

$contactPdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=NULL');
if(!App\Core\DatabaseSchema::hasColumn($contactPdo,'offers','booking_fallback_text'))$contactPdo->query('ALTER TABLE offers ADD COLUMN booking_fallback_text TEXT');
$contactPdo->exec("UPDATE offers SET booking_fallback_text='Synthetische Buchungsinformation' WHERE id=10");
$fallback=$capture($test);
contactRoleAssert($fallback['default']['booking']===App\Services\OfferContactDataService::bookingRowsForPdf(10),'Missing-mail fallback differs');
contactRoleAssert($fallback['default']['booking'][0]['fallback_text']==='Synthetische Buchungsinformation','Saved fallback text lost');
$contactPdo->exec('UPDATE offers SET tenant_id=9 WHERE id=10');
$contactPdo->exec('INSERT INTO tenant_internal_contacts SELECT 9,contact_id FROM tenant_internal_contacts WHERE tenant_id=7');
$otherTest=$test;$otherTest['tenant_id']=9;$otherTest['design']['tenant_id']=9;$otherTest['content']['offer']['tenant_id']=9;$otherTest['warehouse_catalog']['tenant_id']=9;
$otherCapture=$capture($otherTest);
contactRoleAssert($otherCapture['tenant_id']===9&&$otherCapture['default']['booking']===$fallback['default']['booking'],'Authorized other-tenant fallback failed');
echo 'PASS saved missing-mail fallback and separately authorized other tenant.'.PHP_EOL;
