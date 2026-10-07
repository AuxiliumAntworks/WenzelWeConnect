<?php
declare(strict_types=1);
require __DIR__.'/support/mail_signature_live_bootstrap.php';
use App\Services\{MailSignaturePreviewService as Preview,TenantMailConfiguration as Config,MailSignatureService as Signature,TenantMailTemplateStore as Store};
use App\Http\Controller\MailSignaturePreviewController as Controller;
use App\Auth\Auth;
$sign=static fn(int $tenant,int $actor=1,array $extra=[])=>App\Tenancy\PermissionFormContext::sign($extra+['actor'=>$actor,'tenant'=>$tenant,'type'=>'mail_configuration'],'synthetic-preview-key');
$input=array_intersect_key(Config::DEFAULTS,array_flip(Preview::FIELDS));
$input['offer_mail_signature_text']='Live {company.name} {company.logo_url:100}';
$input['sources']=array_fill_keys(Preview::FIELDS,'own');
$render=function(int $tenant,array $input,array $binding)use($pdo):array{
 $_GET=['tenant'=>(string)$tenant];$_POST=$input+$binding+['_csrf'=>'fixture'];http_response_code(200);
 $before=count($pdo->queries);$result=json_decode((new Controller())->preview(),true,512,JSON_THROW_ON_ERROR);
 foreach(array_slice($pdo->queries,$before) as $sql)mailCheck(!preg_match('/^(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP)\b/i',trim($sql)),'Preview must never write: '.$sql);
 return $result;
};
$r=$render(11,$input,$sign(11));mailCheck(str_contains($r['html'],'Live Tenant 11'),'Unsaved text resolves selected tenant');
mailCheck(str_contains($r['html'],'width="100"'),'Unsaved logo width rendered');
mailSame(null,Store::explicitTenant($pdo),'Context restored');
// Actual preview controller: a missing landline must not remove adjacent mobile/email links.
$links=$input;
$links['offer_mail_signature_text']=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<a href="tel:{user.mobile}">{user.mobile.cl}</a><br>Festnetz: <a href="tel:{user.phone}">{user.phone.cl}</a><br><a href="mailto:{user.email}">{user.email}</a><br>{company.logo_url:100}']]]]);
$linkHtml=$render(11,$links,$sign(11))['html'];
mailCheck(str_contains($linkHtml,'href="tel:+4366412345"'),'Preview keeps adjacent mobile link');
mailCheck(str_contains($linkHtml,'href="mailto:fixture@example.test"'),'Preview keeps adjacent email link');
mailCheck(!str_contains($linkHtml,'Festnetz:')&&!str_contains($linkHtml,'%7B'),'Preview removes empty landline only');
mailSame(Signature::html(['tenant_id'=>11],Auth::user(),Preview::values($links,[])), $linkHtml, 'Linked preview equals send renderer');
$r=$render(22,$input,$sign(22));mailCheck(str_contains($r['html'],'Tenant 22')&&!str_contains($r['html'],'<img'),'No foreign logo');
$r=$render(0,$input,$sign(0));mailCheck(!str_contains($r['html'],'Tenant 11'),'Base has no owner fallback');
$inherited=$input;$inherited['sources']['offer_mail_signature_text']='base';$inherited['offer_mail_signature_text']='Forged inherited text';
$r=$render(11,$inherited,$sign(11));mailCheck(str_contains($r['html'],'Grundwert Tenant 11')&&!str_contains($r['html'],'Forged'),'Inheritance resolved server-side');
$disabled=$input;$disabled['offer_mail_signature_enabled']='0';mailSame('',$render(11,$disabled,$sign(11))['html'],'Disable immediately');
$empty=$input;$empty['offer_mail_signature_text']='';mailSame('',$render(22,$empty,$sign(22))['html'],'Empty own signature stays empty');
$logo=$empty;$logo['offer_mail_signature_logo_url']='https://example.test/logo.png';$logo['offer_mail_signature_logo_height']='80';$logo['offer_mail_font_size_pt']='12,5';
$r=$render(22,$logo,$sign(22));mailCheck(str_contains($r['html'],'height:80px')&&str_contains($r['html'],'font-size:11.5pt'),'Logo size and font drafts');
$malformed=$input;$malformed['offer_mail_signature_text']=[];$r=$render(11,$malformed,$sign(11));mailSame(422,http_response_code(),'Malformed input rejected');
foreach([[$sign(22),11],[$sign(11,2),11],[$sign(11,1,['expires'=>1]),11],[['context'=>'bad','signature'=>'bad'],11],[$sign(999),999]] as [$binding,$tenant]){
 $r=$render($tenant,$input,$binding);mailSame(403,http_response_code(),'Forged, expired, wrong actor/tenant rejected');mailCheck(isset($r['error']),'Error response');
}
Auth::$actor=2;mailCheck(isset($render(22,$input,$sign(22,2))['html']),'Normal member own tenant');
foreach([11,0] as $tenant){$render($tenant,$input,$sign($tenant,2));mailSame(403,http_response_code(),'Member cannot view foreign/base');}
Auth::$actor=3;$render(11,$input,$sign(11,3));mailSame(403,http_response_code(),'Locked sysadmin denied');
Auth::$actor=1;$pdo->exec('DELETE FROM user_roles WHERE user_id=1');$render(11,$input,$sign(11));mailSame(403,http_response_code(),'Role revocation live');
$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$_POST=$input+$sign(11)+['_csrf'=>'wrong'];$_GET=['tenant'=>'11'];mailThrows(fn()=>(new Controller())->preview(),'CSRF');
// Existing no-override output remains byte-identical to equivalent draft values.
$values=Preview::values($input,[]);
foreach($values as $key=>$value)$GLOBALS['mail_settings'][$key]=$value;
mailSame(Signature::html(['tenant_id'=>11],Auth::user()),Preview::html($pdo,11,$values,Auth::user()),'Preview equals unchanged send renderer');
$pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=0');
$_GET=[];$_POST=$input+['_csrf'=>'fixture'];mailCheck(isset(json_decode((new Controller())->preview(),true)['html']),'Legacy preview supported');
$render(11,$input,$sign(11));mailSame(403,http_response_code(),'No fallback for inactive tenant path');
echo "Live signature: drafts, inheritance, renderer parity, tenant boundaries, Sysadmin/member/locked/revoked, context/CSRF, no writes passed.\n";
