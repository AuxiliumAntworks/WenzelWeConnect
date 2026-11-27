<?php
use App\Services\{TenantMailTemplateStore,MailSignatureServiceReference,OfferMailTemplateServiceReference,MailBadgeService,MailFooterService,MailDeliveryService,MailMessage,MailTransport};
use App\Tenancy\{TenantOfferMailHtml,TenantOfferMailPortalContext};
require __DIR__.'/MailSignatureServiceReference.php';require __DIR__.'/OfferMailTemplateServiceReference.php';
$setAppearance=static function(array $values)use($pdo):void{
 foreach($values as$key=>$value)$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute([$key,$value]);
 (new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
};
$setAppearance(['system_mail_template_logo_url'=>'http://127.0.0.1:8096/synthetic-logo.svg','offer_mail_signature_logo_url'=>'http://127.0.0.1:8096/synthetic-logo.svg','system_mail_template_footer'=>'Synthetischer Fußtext','system_mail_template_enabled'=>'1','offer_mail_signature_enabled'=>'1']);
$htmlService=new TenantOfferMailHtml($pdo);
$readHtml=static fn(string $mode='pdf',int $actor=1,int $tenant=0,int $offerId=1):array=>$htmlService->data($actor,$tenant?:$w,$offerId,$mode);
$transport=new class implements MailTransport{public ?MailMessage $message=null;public function send(MailMessage $message):bool{$this->message=$message;return true;}};
$referenceHtml=static function(string $mode)use($pdo,$w,$enrich,$readPreparation,$transport):string{
 $o=$enrich();$u=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();$prepared=$readPreparation($mode);
 return TenantMailTemplateStore::within($pdo,$w,function()use($pdo,$w,$mode,$o,$u,$prepared,$transport):string{
  $action=match($mode){'pdf'=>'pdf.send','link'=>'link.send','internal'=>'internal.send'};
  $html=TenantOfferMailPortalContext::within($pdo,1,$w,1,$action,fn()=>OfferMailTemplateServiceReference::html($prepared['bodyDefault'],$o,$u));
  $body=MailFooterService::attach(MailBadgeService::withBadge($html,MailBadgeService::offerMode($mode,$w,$pdo)),'offer_mail_'.($mode==='pdf'?'default':$mode),$w,$pdo);
  if($mode==='link')MailDeliveryService::text('synthetic@example.invalid',$prepared['subjectDefault'],$body,'sender@example.invalid','Synthetic','reply@example.invalid','','',true,null,$transport);
  else MailDeliveryService::pdf('synthetic@example.invalid',$prepared['subjectDefault'],$body,'sender@example.invalid','Synthetic','reply@example.invalid','synthetic.pdf','SYNTHETIC-PDF','','',true,null,$transport);
  repairAssert($transport->message!==null,'Test transport not reached');return $transport->message->body;
 });
};
$comparisons=0;
// Link mail (25.11.2026): the form shows the placeholder instead of an existing link; the link is created when sending.
// The unsent preview keeps no placeholder href (sanitized); when sending, the created link is inserted there.
$linkPreview=static fn(string $mode,string $html):string=>$mode!=='link'?$html:str_replace('<a href="'.App\Tenancy\TenantOfferMailMode::PLACEHOLDER.'">','<a>',str_replace($url,App\Tenancy\TenantOfferMailMode::PLACEHOLDER,$html));
$signatureCases=['',"Mit freundlichen Grüßen\n{user.signature}\n{mandant_innendienst_name}",'<p>{company.name}<br>{user.signature}</p>',json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Mit freundlichen Grüßen {user.signature}']],['type'=>'paragraph','data'=>['text'=>'{company.name}']]]]),'<p><a href="{offer.portal_url}">Angebot öffnen</a></p>',json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Angebot {offer.portal_url}']]]]),'<p>{company.logo_url:100}<br>{company.name}</p>'];
foreach($signatureCases as$index=>$signature){
 $setAppearance(['offer_mail_signature_text'=>$signature]);
 foreach(['pdf','link','internal']as$mode){
  $before=$databaseState();$actual=$readHtml($mode);repairAssert($databaseState()===$before,'HTML preparation wrote rows/schema');
  $expected=$linkPreview($mode,$referenceHtml($mode));
  repairAssert($actual['body']===$expected,'HTML differs: signature '.$index.' / '.$mode);$comparisons++;
  if($index===4&&$mode==='pdf'&&getenv('WECONNECT_HTML_EVIDENCE')){
   $dir=getenv('WECONNECT_HTML_EVIDENCE');if(!is_dir($dir))mkdir($dir,0700,true);
   $prefix='<!doctype html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src http://127.0.0.1:8096; style-src \'unsafe-inline\'"></head><body>';
   file_put_contents($dir.'/before.html',$prefix.$expected.'</body></html>');file_put_contents($dir.'/after.html',$prefix.$actual['body'].'</body></html>');
  }
 }
}
// Signature-only portal exposure needs the same extra right, including aliases in HTML attributes.
$deny('customer_link.open');
foreach(['offer.portal_url','offer_portal_url','offer.url','offer_url']as$key)foreach(['{'.$key.'}','{{'.$key.'}}']as$alias){$setAppearance(['offer_mail_signature_text'=>'<a href="'.$alias.'">Öffnen</a>']);$fails(fn()=>$readHtml());}
$setAppearance(['offer_mail_signature_enabled'=>'0']);repairAssert(!$readHtml()['signaturePortalVariablesRequired'],'Disabled signature required link disclosure');
$setAppearance(['offer_mail_signature_enabled'=>'1','offer_mail_signature_text'=>'<p>Kein Portal</p>']);$readHtml();$restore('customer_link.open');
// Global footer selection, no footer, frame off and signature off preserve existing composition.
$pdo->exec('CREATE TABLE global_mail_footers(id BIGINT PRIMARY KEY,name VARCHAR(160),body LONGTEXT,revision INT)');
$pdo->prepare('INSERT INTO global_mail_footers VALUES(1,?,?,1)')->execute(['Synthetic footer',json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{company.name} · {company.address}']]]])]);
foreach(['legacy','none','1']as$footer)foreach(['0','1']as$frame){
 $t=$activeTemplates;foreach(['default','link','internal']as$key)$t['offer_mail_'.$key.'_footer_choice']=$footer;$saveTemplates($w,$t);
 $setAppearance(['system_mail_template_enabled'=>$frame,'offer_mail_signature_enabled'=>$frame]);
 foreach(['pdf','link','internal']as$mode){$before=$databaseState();$actual=$readHtml($mode);repairAssert($databaseState()===$before,'Footer/frame composition wrote');repairAssert($actual['body']===$linkPreview($mode,$referenceHtml($mode)),'Footer/frame HTML differs: '.$footer.'/'.$frame.'/'.$mode);$comparisons++;}
}
$saveTemplates($w,$activeTemplates);$setAppearance(['system_mail_template_enabled'=>'1','offer_mail_signature_enabled'=>'1','offer_mail_signature_text'=>'<p>Eigene Signatur</p>']);
$deny('pdf.send');$fails(fn()=>$readHtml());$restore('pdf.send');$fails(fn()=>$readHtml('pdf',1,$g,1));
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readHtml());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(3,90)');$readHtml('pdf',3);$fails(fn()=>$readHtml('pdf',3,$g,4));
// Explicit foreign mail configuration; no inherited Wenzel header/footer/signature or database writes.
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/380_tenant_mail_configuration.sql'))as$sql)$pdo->exec($sql);
$pdo->exec("INSERT INTO tenant_mail_configuration_binding(id,legacy_tenant_id,is_active) VALUES(1,$w,1)");
$pdo->exec('CREATE TABLE IF NOT EXISTS tenant_mail_settings(tenant_id INT PRIMARY KEY,values_json LONGTEXT)');
$pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json) VALUES(?,?)')->execute([$g,json_encode(['offer_mail_signature_text'=>'<p>FOREIGN SIGNATURE {company.name}</p>','offer_mail_signature_logo_url'=>'http://127.0.0.1:8096/synthetic-logo.svg','system_mail_template_footer'=>'FOREIGN FOOTER','system_mail_template_primary'=>'#123456'])]);
$t=['offer_mail_default_subject'=>'Foreign offer','offer_mail_default_body'=>'Foreign body','offer_mail_default_eyebrow'=>'Foreign badge'];$saveTemplates($g,$t);
$before=$databaseState();$foreign=$readHtml('pdf',3,$g,4);repairAssert($databaseState()===$before,'Foreign HTML wrote');
foreach(['FOREIGN SIGNATURE','FOREIGN FOOTER','Foreign signature company','#123456']as$text)repairAssert(str_contains($foreign['body'],$text),'Missing foreign appearance: '.$text);
repairAssert(!str_contains($foreign['body'],'Wenzel Test')&&!str_contains($foreign['body'],'Eigene Signatur')&&!str_contains($foreign['body'],'Synthetischer Fußtext'),'Foreign content inherited Wenzel settings');
$pdo->exec('DELETE FROM user_roles WHERE user_id=3');$fails(fn()=>$readHtml('pdf',3));
repairAssert(!$pdo->inTransaction()&&TenantMailTemplateStore::explicitTenant($pdo)===null,'HTML snapshot/context leaked');
echo 'HTML mail preparation: '.$comparisons." byte-identical whole-message comparisons through memory-only transport; signature-link permissions, disabled signatures, footer choices/frame, tenant/Sysadmin boundaries and read-only preservation passed.\n";
