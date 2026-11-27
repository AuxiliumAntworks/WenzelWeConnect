<?php
use App\Services\{TenantMailTemplateStore,OfferMailTemplateServiceReference,MailBadgeService,MailFooterService,MailDeliveryService};
use App\Tenancy\{TenantOfferMailHtml,TenantOfferMailPortalContext,TenantOfferMailLinks};

// Restore the legacy-owner appearance after the preceding foreign-configuration cases.
$pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=0');
$setAppearance(['offer_mail_signature_enabled'=>'1','offer_mail_signature_text'=>'<p>{company.name}<br>{user.signature}</p>','system_mail_template_enabled'=>'1']);
$edited=new TenantOfferMailHtml($pdo);
$compose=static fn(string $body,string $subject='  Eigener Betreff {offer.number}  ',string $mode='pdf',int $actor=1,int $tenant=0,int $offerId=1):array=>$edited->submitted($actor,$tenant?:$w,$offerId,$mode,compact('body','subject'));
$referenceEdited=static function(string $body,string $subject,string $mode)use($pdo,$w,$enrich,$transport):array{
 $o=$enrich();$u=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();
 return TenantMailTemplateStore::within($pdo,$w,function()use($pdo,$w,$o,$u,$body,$subject,$mode,$transport):array{
  $action=match($mode){'pdf'=>'pdf.send','link'=>'link.send','internal'=>'internal.send'};
  $html=TenantOfferMailPortalContext::within($pdo,1,$w,1,$action,fn()=>OfferMailTemplateServiceReference::html($body,$o,$u));
  $html=MailFooterService::attach(MailBadgeService::withBadge($html,MailBadgeService::offerMode($mode,$w,$pdo)),'offer_mail_'.($mode==='pdf'?'default':$mode),$w,$pdo);
  MailDeliveryService::text('synthetic@example.invalid',trim($subject),$html,'sender@example.invalid','Synthetic','reply@example.invalid','','',true,null,$transport);
  return ['subject'=>$transport->message->subject,'body'=>$transport->message->body,'html'=>$transport->message->html];
 });
};
$literal='http://127.0.0.1:8088/angebot?token='.$portalToken;
$bodies=[
 '',"Individuelle Einleitung\n{customer.name}: {offer.number}\nMit freundlichen Grüßen {user.signature}",
 '<h2>Änderung &amp; Ergänzung</h2><p>{offer.title}</p><ul><li>Erster Punkt</li><li>Zweiter Punkt</li></ul>',
 json_encode(['blocks'=>[['type'=>'header','data'=>['text'=>'Geänderte Nachricht','level'=>2]],['type'=>'paragraph','data'=>['text'=>'{customer.name} · {offer.number}']],['type'=>'list','data'=>['style'=>'unordered','items'=>['Punkt 1','Punkt 2']]],['type'=>'paragraph','data'=>['text'=>'Mit freundlichen Grüßen {user.signature}']]]]),
 '<p><a href="{offer.portal_url}">Angebot ansehen</a></p>',
 'Mein gespeicherter Kundenlink: '.$literal,
 '<a href="'.$literal.'&amp;source=mail">Öffnen</a>',
 '<div class="w-mail-signature">Bereits enthaltene Signatur</div>',
 '<p>{company.logo_url:100}</p><p>{{customer_salutation_formal}}</p>',
];
$count=0;
foreach($bodies as $index=>$body)foreach(['pdf','link','internal']as$mode){
 $subject='  Eigener Betreff {offer.number}  ';
 $state=$databaseState();$actual=$compose($body,$subject,$mode);repairAssert($state===$databaseState(),'Edited composition wrote database/schema');
 $expected=$referenceEdited($body,$subject,$mode);
 // Link mail (25.11.2026): a portal placeholder becomes the marker that the delivery replaces by the new customer link.
 if($mode==='link'&&str_contains($body,'{offer.portal_url}'))$expected['body']=str_replace($literal,App\Tenancy\TenantOfferMailMode::MARKER,$expected['body']);
 foreach($expected as$key=>$value)repairAssert($actual[$key]===$value,'Edited legacy parity: '.$index.'/'.$mode.'/'.$key);
 repairAssert($actual['subject']==='Eigener Betreff {offer.number}','Submitted subject was expanded');$count++;
 if($index===3&&$mode==='pdf'&&getenv('WECONNECT_HTML_EVIDENCE')){
  $dir=getenv('WECONNECT_HTML_EVIDENCE');$prefix='<!doctype html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src http://127.0.0.1:8096; style-src \'unsafe-inline\'"></head><body>';
  file_put_contents($dir.'/edited-before.html',$prefix.$expected['body'].'</body></html>');file_put_contents($dir.'/edited-after.html',$prefix.$actual['body'].'</body></html>');
 }
}
// A removed default portal placeholder is irrelevant; actual body/signature/literal URLs remain protected.
$deny('customer_link.open');
$compose('Individueller Text ohne Kundenlink','Eigener Betreff','link');
$t=$activeTemplates;$t['offer_mail_default_subject']='{offer.portal_url}';$t['offer_mail_default_body']='{offer.portal_url}';$saveTemplates($w,$t);
$compose('Individueller Text ohne Kundenlink');
foreach(['offer.portal_url','offer_portal_url','offer.url','offer_url']as$key)foreach(['{'.$key.'}','{{'.$key.'}}']as$alias)$fails(fn()=>$compose('<a href="'.$alias.'">Öffnen</a>'));
foreach([$literal,$literal.'.','<a href="'.$literal.'&amp;source=mail">Link</a>',str_replace('?token=','?%74oken=',$literal),str_replace('http:','',$literal),'/angebot?token='.$portalToken,'/angebot/download?token='.$portalToken]as$body)$fails(fn()=>$compose($body));
$fails(fn()=>$compose('Unveränderter Text',$literal));
$setAppearance(['offer_mail_signature_text'=>'<a href="'.$literal.'">Signatur-Link</a>']);$fails(fn()=>$compose('Eigener Text'));
$compose('<div class="w-mail-signature">Bereits enthaltene eigene Signatur</div>');
$setAppearance(['offer_mail_signature_enabled'=>'0']);$compose('Eigener Text');
$setAppearance(['offer_mail_signature_enabled'=>'1','offer_mail_signature_text'=>'<p>Eigene Signatur</p>']);
$restore('customer_link.open');$saveTemplates($w,$activeTemplates);

// Repeat the same opened form against a second connection's committed revocations.
$opened=['body'=>$literal,'subject'=>'Bereits geöffnet'];$edited->submitted(1,$w,1,'pdf',$opened);
$other=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$other->exec('UPDATE tenant_offer_public_links SET is_enabled=0');
$state=$databaseState();$fails(fn()=>$edited->submitted(1,$w,1,'pdf',$opened));repairAssert($state===$databaseState(),'Revoked link regenerated');
$other->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
$other->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$edited->submitted(1,$w,1,'pdf',$opened));$other->exec("UPDATE users SET status='active' WHERE id=1");
foreach(['pdf'=>'pdf.send','link'=>'link.send','internal'=>'internal.send']as$mode=>$action){$deny($action);$fails(fn()=>$compose('Eigener Text','Eigener Betreff',$mode));$restore($action);}
$other->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$fails(fn()=>$compose('Eigener Text'));$other->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
$fails(fn()=>$compose($literal,'Eigener Betreff','pdf',1,$g,1));
$fails(fn()=>$compose(str_replace('127.0.0.1','unrelated.example.invalid',$literal)));
$pdo->prepare('UPDATE offers SET public_access_token=? WHERE id=1')->execute([str_repeat('e',48)]);$fails(fn()=>$compose($literal));$pdo->prepare('UPDATE offers SET public_access_token=? WHERE id=1')->execute([$portalToken]);
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(3,90)');$compose($literal,'Sysadmin','pdf',3);
$pdo->exec("UPDATE users SET status='locked' WHERE id=3");$fails(fn()=>$compose($literal,'Sysadmin','pdf',3));$pdo->exec("UPDATE users SET status='active' WHERE id=3;DELETE FROM user_roles WHERE user_id=3");$fails(fn()=>$compose($literal,'Sysadmin','pdf',3));
try{TenantOfferMailLinks::assertInSnapshot($pdo,1,$w,1,'pdf',$literal);throw new RuntimeException('Unowned link-check snapshot accepted');}catch(LogicException){}
foreach([['subject'=>[],'body'=>'x'],['subject'=>' ','body'=>'x'],['subject'=>'x','body'=>[]]]as$bad){try{$edited->submitted(1,$w,1,'pdf',$bad);throw new RuntimeException('Bad message input accepted');}catch(InvalidArgumentException){}}
repairAssert(!$pdo->inTransaction()&&TenantMailTemplateStore::explicitTenant($pdo)===null,'Edited composition leaked context');
echo 'Edited mail: '.$count." byte-identical full-message comparisons; untouched subject semantics, original Editor/HTML rendering, removed defaults, literal/attribute/encoded links, committed revocations, tenant/account/Sysadmin boundaries and read-only preservation passed.\n";
