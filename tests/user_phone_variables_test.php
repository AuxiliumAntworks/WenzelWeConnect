<?php
declare(strict_types=1);
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\{SignatureTemplateService, EditorVariableCatalogService, NewsletterService};
use App\Views\UserSignatureRenderer;
function current_user_id(): int { return 7; }
$pdo=communicationFixture();
foreach ([['phone'=>'+43 316 000 123-45','mobile'=>'+43 664 000 1234'],['phone'=>'','mobile'=>'+43 664 000 1234'],['phone'=>'+43 316 000 123-45','mobile'=>''],[],['phone'=>'"<&>','mobile'=>'<&"']] as $values) {
    $old='<p>T: {phone}</p><p>M: {mobile}</p>';
    $new='<p>T: {user.phone}</p><p>M: {user.mobile}</p>';
    mailSame(UserSignatureRenderer::html($values,$old),UserSignatureRenderer::html($values,$new),'Canonical names preserve separate values and escaping');
    $rendered=SignatureTemplateService::renderHtml($pdo,$values,$new);
    mailCheck(!str_contains($rendered,'{user.'),'Template service resolves both canonical names');
    mailSame(e((string)($values['phone']??'')).'|'.e((string)($values['mobile']??'')),UserSignatureRenderer::html($values,'{user.phone}|{user.mobile}'),'No mobile/landline substitution');
}
$template='<p>Telefon {user.phone} / Mobil {user.mobile}</p>';
SignatureTemplateService::saveTemplateHtml($pdo,$template);
mailCheck(str_contains(SignatureTemplateService::templateHtml($pdo),'{user.mobile}'),'Saved template retains canonical placeholder');
mailCheck(!str_contains(SignatureTemplateService::renderHtml($pdo,['phone'=>'+43 316 123','mobile'=>'+43 664 456']),'{user.'),'Reloaded saved template renders');
foreach(['signature','newsletter-signature'] as $context) {
    $tokens=array_column(EditorVariableCatalogService::items($context),'token');
    foreach(['{user.phone}','{user.mobile}'] as $token)mailCheck(in_array($token,$tokens,true),$context.' offers '.$token);
    foreach(['{phone}','{mobile}'] as $token)mailCheck(!in_array($token,$tokens,true),$context.' hides legacy '.$token);
}
$service=(new ReflectionClass(NewsletterService::class))->newInstanceWithoutConstructor();
$method=new ReflectionMethod(NewsletterService::class,'signatureVariableMap');
foreach([false,true] as $escape){
    $map=$method->invoke($service,['signature_values'=>['phone'=>'+43 <123>','mobile'=>'+43 &456']],$escape);
    mailSame($map['{phone}'],$map['{user.phone}'],'Newsletter landline alias');
    mailSame($map['{mobile}'],$map['{user.mobile}'],'Newsletter mobile alias');
}
mailCheck(str_contains(UserSignatureRenderer::defaultHtml(),'{user.phone}') && str_contains(UserSignatureRenderer::defaultHtml(),'{user.mobile}'),'Default uses canonical names');
echo "user_phone_variables_test: ok\n";
// Real persisted values: neither another user nor the current session may be substituted.
App\Services\UserSignatureService::saveValues($pdo,7,['phone'=>'+43 316 111','mobile'=>'+43 664 222'],[],7);
App\Services\UserSignatureService::saveValues($pdo,8,['phone'=>'+49 30 333','mobile'=>'+49 170 444'],[],8);
$phones=App\Services\UserPhoneVariableService::forUser($pdo,['id'=>7]);
mailSame('+43 316 111',$phones['{user.phone}'],'Selected user landline');
mailSame('+43 664 222',$phones['{user.mobile}'],'Selected user mobile');
mailSame('',App\Services\UserPhoneVariableService::forUser($pdo,[])['{user.mobile}'],'No session fallback without selected user');
mailSame('+49 170 444',App\Services\UserPhoneVariableService::forUser($pdo,['id'=>8])['{user.mobile}'],'Second user stays isolated');
$user=['id'=>7,'name'=>'Test','email'=>'test@example.invalid'];
$maps=[
 'price-request'=>App\Services\SpotPriceRequestService::mailTemplateMap([],[],$user),
 'lead'=>App\Services\LeadMailTemplateDataService::values([],$user),
 'introduction'=>App\Services\CustomerIntroductionTemplateService::values($pdo,7,[],$user),
 'invitation'=>App\Services\UserInvitationTemplateService::templateMap($pdo,$user,'https://example.invalid/invite'),
 'tender-documents'=>App\Services\TenderMailService::finalDocumentsTemplateMap([],$user,'https://example.invalid/download',time(),[]),
];
foreach($maps as $context=>$map){
 foreach($phones as $key=>$value)mailSame($value,$map[$key],$context.' resolves '.$key);
 $html=App\Services\MailEditorService::htmlWithMap('<p>{user.phone} / {user.mobile}</p>',$map);
 mailCheck(str_contains($html,'+43 316 111')&&str_contains($html,'+43 664 222'),$context.' HTML resolves both numbers');
}
echo "Persisted user phone/mail integration: ok\n";

$rich=new ReflectionMethod(NewsletterService::class,'renderRichText');
foreach([false,true] as $signature)foreach(['{user.phone}|{user.mobile}','<p>{user.phone}|{user.mobile}</p>'] as $content){
 $result=$rich->invoke($service,$content,['signature_values'=>['phone'=>'+43 <123>','mobile'=>'+43 &456']],$signature);
 mailCheck(str_contains($result,'+43 &lt;123&gt;')&&str_contains($result,'+43 &amp;456'),'Newsletter HTML/plain canonical phone values escape correctly');
}
echo "Newsletter canonical phone rendering: ok\n";
