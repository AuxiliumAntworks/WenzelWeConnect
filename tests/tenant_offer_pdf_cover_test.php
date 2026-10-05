<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function coverAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],
 'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'customer_contact_id'=>31,'offer_number'=>'TEST-007','title'=>'Transport & Logistik','offer_date'=>'2026-09-22','valid_until'=>'2026-10-22'],
 'offer_customer_contacts'=>[['customer_contact_id'=>31],['customer_contact_id'=>32]],
 'offer_contact_assignments'=>[['contact_id'=>41,'assignment_role'=>'processor','show_on_pdf'=>1],['contact_id'=>42,'assignment_role'=>'sales','show_on_pdf'=>0,'show_on_offer'=>1]]],
 'parties'=>['recipient'=>['id'=>9,'name'=>'Muster & Partner <Test>','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT'],
 'recipient_country_name'=>'Österreich','customer_contacts'=>[31=>['id'=>31,'customer_id'=>9,'first_name'=>'Anna','last_name'=>'Test','email'=>'anna@example.invalid'],32=>['id'=>32,'customer_id'=>9,'first_name'=>'Max','last_name'=>'Muster']],
 'internal_contacts'=>[41=>['id'=>41,'name'=>'Petra Intern','email'=>'petra@example.invalid','phone'=>'+43 000'],42=>['id'=>42,'name'=>'HIDDEN SALES']]],'assets'=>['images'=>['customer_logo'=>null]]];
$service=new App\Tenancy\TenantOfferPdfCover();$html=$service->render($stand);
coverAssert(substr_count($html,'Anna Test')===1&&str_contains($html,'Max Muster'),'Customer contact ordering/deduplication wrong');
coverAssert(str_contains($html,'Petra Intern')&&!str_contains($html,'HIDDEN SALES'),'PDF contact visibility ignored');
coverAssert(str_contains($html,'Muster &amp; Partner &lt;Test&gt;')&&str_contains($html,'Österreich'),'Escaping or captured country missing');
coverAssert(str_contains($html,'2026-09-22')&&str_contains($html,'2026-10-22'),'Date formatting incorrect');
$hidden=$stand;$hidden['content']['offer_contact_assignments'][0]['show_on_pdf']=0;
coverAssert(!str_contains($service->render($hidden),'Petra Intern'),'Hidden contact still visible');
$blank=$stand;$blank['content']['offer']['offer_date']='';
coverAssert(!str_contains($service->render($blank),date('Y-m-d')),'Current date fallback in captured cover');
$blank['date_fallback']='2025-12-31';
coverAssert(str_contains($service->render($blank),'2025-12-31'),'Captured legacy date fallback missing');
$withLogo=$stand;$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
$withLogo['assets']['images']['customer_logo']=['content_base64'=>base64_encode($png),'size'=>strlen($png),'mime_type'=>'image/png','sha256'=>hash('sha256',$png)];
coverAssert(str_contains($service->render($withLogo),'src="data:image/png;base64,'),'Captured logo not used');
$legacyVisible=$stand;unset($legacyVisible['content']['offer_contact_assignments'][1]['show_on_pdf']);
coverAssert(str_contains($service->render($legacyVisible),'HIDDEN SALES'),'Explicit legacy visibility fallback ignored');
$branch=$stand;$branch['parties']['recipient']['name']='Niederlassung';$branch['parties']['recipient']['city']='Linz';
coverAssert(str_contains($service->render($branch),'Niederlassung')&&str_contains($service->render($branch),'Linz'),'Captured branch recipient ignored');
$foreign=$stand;$foreign['parties']['customer_contacts'][31]['customer_id']=99;
$missing=$stand;unset($missing['parties']['internal_contacts'][41]);
$invalid=$stand;$invalid['content']['offer']['valid_until']='2026-02-30';
$badLogo=$stand;$badLogo['assets']['images']['customer_logo']=['content_base64'=>base64_encode('bad'),'size'=>3,'mime_type'=>'image/png','sha256'=>'wrong'];
foreach([$foreign,$missing,$invalid,$badLogo] as $bad){try{$service->render($bad);throw new RuntimeException('Invalid cover stand accepted');}catch(DomainException){}}
coverAssert($service->render($stand)===$html,'Cover is not deterministic');
if($path=getenv('TENANT_COVER_TEST_PDF')){
 $layout=(new App\Tenancy\TenantOfferPdfLayout())->build($stand);
 $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-cover-mpdf','margin_top'=>20,'margin_bottom'=>20]);
 $pdf->SetHTMLFooter($layout['footer_html']);$pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);
 $pdf->WriteHTML($html);$pdf->Output($path,'F');
}
echo "Tenant PDF cover: explicit contacts, visibility, deduplication, captured country, dates, escaping and invalid references passed.\n";
