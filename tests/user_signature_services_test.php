<?php
declare(strict_types=1);
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\{UserSignatureService, SignatureFieldService, SignatureTemplateService, SignatureM365ProfileService, OfferCompanySignatureService};
use App\Views\UserSignatureRenderer;

$pdo=communicationFixture();
communicationSetting($pdo,'signature_company_name','Müller & Söhne');
communicationSetting($pdo,'signature_website_url','http://www.example.test/österreich?x=1&y=2');
$values=UserSignatureService::effectiveValues($pdo,7);
mailSame('Jörg Müller',$values['name'],'Microsoft display name fallback');
mailSame('https://example.test/österreich?x=1&y=2',$values['url'],'HTTPS website normalized');
UserSignatureService::saveValues($pdo,7,['name'=>'Verboten','position'=>'Geschäftsführung','phone'=>'+43 123','extra'=>'Grüße aus Österreich'],['position'=>1,'phone'=>1],7);
$rows=UserSignatureService::values($pdo,7);
mailCheck(!isset($rows['name']),'Read-only name is not saved');
mailSame('pending_approval',$rows['position']['ad_status'],'Approval field queued');
mailSame('pending_sync',$rows['phone']['ad_status'],'Writeback without approval queued');
mailSame('local',$rows['extra']['ad_status'],'Local field stays local');
mailCheck(str_contains((string)$pdo->query('SELECT signature_text FROM users WHERE id=7')->fetchColumn(),'Grüße aus Österreich'),'Legacy user signature updated');
mailSame([],UserSignatureService::values($pdo,8),'Second user remains isolated');
$count=SignatureM365ProfileService::import($pdo,7,['displayName'=>'Jörg Weiß','jobTitle'=>'Vertrieb Österreich','businessPhones'=>['','+43 456'],'companyName'=>'Ignored tenant company'],8);
mailSame(3,$count,'Only configured AD fields imported');
$values=UserSignatureService::effectiveValues($pdo,7);
mailSame('Müller & Söhne',$values['company'],'System company survives profile import');
mailSame('+43 456',$values['phone'],'First nonempty Graph phone imported');
mailSame('Grüße aus Österreich',$values['extra'],'Local supplement survives import');
$template='<p>{name}</p><p>{company}</p><a href="{website}">{website}</a><img src="{logo_url:999}" width="999" style="width:999px"><p>{extra}</p>';
$values['logo_url']='https://example.test/logo?x=1&y=2';
$html=SignatureTemplateService::renderHtml($pdo,$values,$template);
mailCheck(str_contains($html,'Müller &amp; Söhne') && str_contains($html,'Jörg Weiß'),'Umlauts and HTML escaping');
mailCheck(str_contains($html,'height="300"') && !str_contains($html,'width="999"'),'Logo height clamped and old dimensions removed');
mailCheck(str_contains($html,'href="https://example.test/österreich?x=1&amp;y=2"'),'Display domain links to full HTTPS URL');
foreach(['','<p>&nbsp;</p>'] as $empty){
    $normalized=UserSignatureRenderer::normalizeTemplateHtml($empty);
    mailCheck(str_contains($normalized,'{name}')&&!str_contains($normalized,'"blocks"'),'Empty editor uses the default template');
}
$normalized=UserSignatureRenderer::normalizeTemplateHtml(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Grüße {name}']]]],JSON_UNESCAPED_UNICODE));
mailCheck(str_contains($normalized,'Grüße {name}')&&!str_contains($normalized,'"blocks"'),'Editor.js is rendered without JSON artifacts');
mailSame(['company'=>'Fallback'],OfferCompanySignatureService::values($pdo,['id'=>21],['company'=>'Fallback']),'Offer without company keeps defaults');
// Read configuration from the supplied PDO even when the application default is different.
$other=communicationFixture();
communicationSetting($other,'signature_company_name','Andere Firma');
mailSame('Müller & Söhne',UserSignatureService::defaults($pdo,7)['company'],'Explicit connection controls signature configuration');
echo "user signature services test passed\n";
