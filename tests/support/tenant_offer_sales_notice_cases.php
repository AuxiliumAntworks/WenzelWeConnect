<?php
use App\Services\{MailMessage,MailTransport,OfferSalesNotificationServiceReference,TenantMailTemplateStore};
use App\Tenancy\{TenantOfferSalesNoticePreparation,TenantOfferMailPortalContext};
require __DIR__.'/OfferSalesNotificationServiceReference.php';
// Mail configuration is active after the shared HTML suite; vary its real tenant values, not obsolete globals.
$noticeAppearance=[];
foreach($pdo->query('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1')->fetchAll()as$row){
 if(array_key_exists($row['setting_key'],App\Services\TenantMailConfiguration::DEFAULTS))$noticeAppearance[$row['setting_key']]=$row['setting_value'];
}
$setNoticeAppearance=static function(array $values)use($pdo,$w,&$noticeAppearance):void{
 $noticeAppearance=array_replace($noticeAppearance,$values);
 $pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json) VALUES(?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json)')->execute([$w,json_encode($noticeAppearance)]);
 foreach($values as$key=>$value)repairAssert(App\Services\TenantMailConfiguration::read($pdo,$key,'',$w)===$value,'Appearance fixture did not become effective: '.$key);
};
$setNoticeAppearance(['system_mail_template_enabled'=>'1','offer_mail_signature_enabled'=>'1','offer_mail_signature_text'=>'<p>Eigene Signatur</p>']);

$pdo->exec('CREATE TABLE offer_mail_log(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,sent_by INT,to_email TEXT,cc_email TEXT,bcc_email TEXT,reply_to_email TEXT,subject TEXT,body LONGTEXT,attachment_filename TEXT,status VARCHAR(30),error_message TEXT,sender_connection_id INT,sender_mailbox_id INT,from_email TEXT,created_at DATETIME)');
$pdo->exec('CREATE TABLE IF NOT EXISTS user_preferences(user_id INT,preference_key VARCHAR(100),preference_value TEXT,PRIMARY KEY(user_id,preference_key))');
$pdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=1 AND assignment_role='sales'");
$contactFixtures=[
 [701,'Änne & Vertrieb','one@example.invalid',1],
 [702,'Zweite Person','two@example.invalid',1],
 [703,'Doppeladresse','ONE@example.invalid',1],
 [704,'Fehlende Adresse','',1],
 [705,'Ungültige Adresse','kein-email',1],
 [706,'Deaktiviert','inactive@example.invalid',0],
 [707,'','emptyname@example.invalid',1],
];
foreach($contactFixtures as[$id,$name,$email,$active]){
 $pdo->prepare('INSERT INTO wenzel_contacts(id,name,email,is_active,sort_order) VALUES(?,?,?,?,?)')->execute([$id,$name,$email,$active,$id]);
 $pdo->prepare('INSERT INTO tenant_internal_contacts VALUES(?,?)')->execute([$w,$id]);
 $pdo->prepare("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role) VALUES(1,?,'sales')")->execute([$id]);
}
$noticeService=new TenantOfferSalesNoticePreparation($pdo);
$customerMessage=static fn(string $to='customer@example.invalid',string $cc='',string $bcc='',int $tenant=0):MailMessage=>new MailMessage($to,'Kundenbetreff & Titel','Customer body','original@example.invalid','Original Absender','reply@example.invalid',$cc,$bcc,true,[],'pdf',$tenant?:$w);
$readNotice=static fn(?MailMessage $message=null,int $actor=1,int $tenant=0,int $offerId=1):array=>$noticeService->prepare($actor,$tenant?:$w,$offerId,$message??$customerMessage());
$noticeTransport=new class implements MailTransport{public array $messages=[];public function send(MailMessage $message):bool{$this->messages[]=$message;return true;}};
$noticeComparisons=0;
$compareNotice=static function(?MailMessage $customer=null)use($pdo,$w,$enrich,$readNotice,$customerMessage,$noticeTransport,$databaseState,&$noticeComparisons):array{
 $customer??=$customerMessage();$before=$databaseState();$actual=$readNotice($customer);repairAssert($databaseState()===$before,'Notice preparation changed data/schema');
 $noticeTransport->messages=[];$offer=$enrich();$user=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();
 $expected=TenantMailTemplateStore::within($pdo,$w,fn()=>TenantOfferMailPortalContext::within($pdo,1,$w,1,'pdf.send',fn()=>(new OfferSalesNotificationServiceReference)->notify($pdo,1,$offer,$user,$customer->to,$customer->cc,$customer->bcc,$customer->subject,$customer->fromEmail,$customer->fromName,$customer->replyTo,null,$noticeTransport)));
 repairAssert($expected['failed']===0,'Reference delivery failed');
 $counts=$actual['result'];$counts['sent']=count($actual['messages']);repairAssert($counts===$expected,'Notice counter mismatch: '.json_encode([$counts,$expected]));
 repairAssert(count($actual['messages'])===count($noticeTransport->messages),'Recipient count differs');
 foreach($actual['messages']as$i=>$notice){$a=get_object_vars($notice['message']);$b=get_object_vars($noticeTransport->messages[$i]);$b['tenantId']=$w;
  if($a!==$b){$dir=getenv('WECONNECT_SALES_EVIDENCE');if($dir){file_put_contents($dir.'/failure-before.html',$b['body']);file_put_contents($dir.'/failure-after.html',$a['body']);}throw new RuntimeException('Whole notice differs at '.$noticeComparisons.'/'.$i.' fields: '.implode(',',array_keys(array_filter($a,static fn($v,$k)=>$v!==$b[$k],ARRAY_FILTER_USE_BOTH))));}
  $noticeComparisons++;
 }
 return $actual;
};
$initial=$compareNotice();repairAssert($initial['result']['assigned']===6&&$initial['result']['missing_email']===2&&count($initial['messages'])===3,'Accountless/invalid/duplicate/contact activity behavior');
repairAssert(array_column($initial['messages'],'contact_id')===[701,702,707],'Original contact order/dedupe changed');
repairAssert(str_contains($initial['messages'][2]['message']->body,'Kundenbetreuer'),'Missing name fallback lost');
foreach([['ONE@example.invalid','',''],['customer@example.invalid',' two@example.invalid;one@example.invalid ',''],['customer@example.invalid','','one@example.invalid,TWO@example.invalid'],['one@example.invalid','two@example.invalid','emptyname@example.invalid']]as[$to,$cc,$bcc])$compareNotice($customerMessage($to,$cc,$bcc));
// Preference by explicit contact link takes precedence over different user email and needs no membership.
$pdo->exec("INSERT INTO users(id,status,name,email,wenzel_contact_id) VALUES(701,'active','Linked preference','other@example.invalid',701)");
$pdo->exec("INSERT INTO user_preferences(user_id,preference_key,preference_value) VALUES(701,'notifications.offer_sent','0')");
repairAssert($compareNotice()['result']['disabled']===1,'Explicit contact preference ignored');
$pdo->exec("UPDATE user_preferences SET preference_value='1' WHERE user_id=701");$compareNotice();
$pdo->exec("UPDATE users SET status='locked' WHERE id=701");repairAssert($compareNotice()['result']['disabled']===1,'Locked linked user ignored');
$pdo->exec("UPDATE users SET status='active',wenzel_contact_id=NULL,email='one@example.invalid' WHERE id=701");
$pdo->exec("UPDATE user_preferences SET preference_value='0' WHERE user_id=701");repairAssert($compareNotice()['result']['disabled']===1,'Legacy email preference ignored');
$pdo->exec('DELETE FROM user_preferences WHERE user_id=701');$pdo->exec('DELETE FROM users WHERE id=701');
// Actual production body composition: defaults, empty title, customized plain/HTML/Editor.js, signatures and frame/footer.
$noticeTemplates=$activeTemplates;
$templateCases=[[],['offer_sales_sent_notice_subject'=>'Angebot versendet: {offer.number} · {customer.name}'],
 ['offer_sales_sent_notice_subject'=>'Für {sales.name}: {mail.subject}','offer_sales_sent_notice_body'=>"Hallo {sales.name}\n{sales.email}\n{mail.to}\n{mail.subject}\n{user.signature}\n{offer.admin_url}"],
 ['offer_sales_sent_notice_subject'=>'{customer.name} / {offer.title}','offer_sales_sent_notice_body'=>'<p>{sales.name} &amp; Team</p><p>{user.signature}</p><a href="{offer.admin_url}">Angebot öffnen</a>'],
 ['offer_sales_sent_notice_body'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Hallo {sales.name} &amp; Team']],['type'=>'paragraph','data'=>['text'=>'<a href="{offer.portal_url}">Angebot</a> {mail.subject}']]]])],
 ['offer_sales_sent_notice_body'=>'<div class="w-mail-signature">Eigene Signatur {sales.name}</div>'],
];
foreach($templateCases as$case){
 $saveTemplates($w,$case+$noticeTemplates);
 foreach(['<p>Signatur {company.name}</p>','<a href="{offer.portal_url}">Angebot öffnen</a>','']as$signature){
  $setNoticeAppearance(['offer_mail_signature_text'=>$signature]);$compareNotice();
 }
}
$saveTemplates($w,$noticeTemplates);$setNoticeAppearance(['offer_mail_signature_text'=>'<p>Signatur {company.name}</p>']);
$title=$pdo->query('SELECT title FROM offers WHERE id=1')->fetchColumn();$pdo->exec("UPDATE offers SET title='' WHERE id=1");$compareNotice();$pdo->prepare('UPDATE offers SET title=? WHERE id=1')->execute([$title]);
foreach(['legacy','none','1']as$footer)foreach(['0','1']as$frame){$saveTemplates($w,['offer_sales_sent_notice_footer_choice'=>$footer,'offer_sales_sent_notice_eyebrow'=>'Angebot versendet']+$noticeTemplates);$setNoticeAppearance(['system_mail_template_enabled'=>$frame,'offer_mail_signature_enabled'=>$frame]);$compareNotice();}
$saveTemplates($w,$noticeTemplates);$setNoticeAppearance(['system_mail_template_enabled'=>'1','offer_mail_signature_enabled'=>'1']);
$final=$compareNotice();
if($dir=getenv('WECONNECT_SALES_EVIDENCE')){
 $prefix='<!doctype html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src http://127.0.0.1:8096; style-src \'unsafe-inline\'"></head><body>';
 file_put_contents($dir.'/before.html',$prefix.$noticeTransport->messages[0]->body.'</body></html>');file_put_contents($dir.'/after.html',$prefix.$final['messages'][0]['message']->body.'</body></html>');
}
// Link disclosure is additional only if used. No permission on an unused customer default template.
$deny('customer_link.open');$readNotice();
foreach(['offer.portal_url','offer_portal_url','offer.url','offer_url']as$key)foreach(['{'.$key.'}','{{'.$key.'}}']as$alias){
 foreach(['offer_sales_sent_notice_subject','offer_sales_sent_notice_body']as$field){$saveTemplates($w,[$field=>'<a href="'.$alias.'">Öffnen</a>']+$noticeTemplates);$fails(fn()=>$readNotice());}
}
$saveTemplates($w,$noticeTemplates);$setNoticeAppearance(['offer_mail_signature_text'=>'<a href="{offer.portal_url}">Öffnen</a>']);$fails(fn()=>$readNotice());
$setNoticeAppearance(['offer_mail_signature_enabled'=>'0']);$readNotice();$setNoticeAppearance(['offer_mail_signature_enabled'=>'1','offer_mail_signature_text'=>'']);$restore('customer_link.open');
$deny('pdf.send');$fails(fn()=>$readNotice());$restore('pdf.send');
$fails(fn()=>$readNotice($customerMessage(tenant:$g)));
$fails(fn()=>$readNotice($customerMessage(tenant:$g),1,$g,1));
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readNotice());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=702");$fails(fn()=>$readNotice());$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,702)");
$pdo->exec('INSERT INTO user_roles VALUES(3,90)');$readNotice(actor:3);
$pdo->exec("UPDATE users SET status='locked' WHERE id=3");$fails(fn()=>$readNotice(actor:3));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
// A second tenant uses its own assigned contacts and appearance, never the Wenzel recipient list.
$foreignMessage=$customerMessage(tenant:$g);
$empty=$readNotice($foreignMessage,3,$g,4);repairAssert($empty['result']['assigned']===0&&$empty['messages']===[],'Unassigned offer inherited contacts');
$pdo->exec("INSERT INTO wenzel_contacts(id,name,email,is_active,sort_order) VALUES(801,'Fremder Vertrieb','foreign-sales@example.invalid',1,0)");
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($g,801);INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role) VALUES(4,801,'sales')");
$saveTemplates($g,['offer_sales_sent_notice_subject'=>'Fremdes Angebot {offer.number}','offer_sales_sent_notice_body'=>'Fremder Vertrieb {sales.name} {company.name}','offer_sales_sent_notice_eyebrow'=>'Fremde Information']);
$beforeForeign=$databaseState();$foreign=$readNotice($foreignMessage,3,$g,4);
repairAssert($databaseState()===$beforeForeign&&count($foreign['messages'])===1&&$foreign['messages'][0]['contact_id']===801,'Foreign plan wrote data or mixed contacts');
$foreignBody=$foreign['messages'][0]['message']->body;
foreach(['FOREIGN SIGNATURE','FOREIGN FOOTER','Foreign signature company','Fremde Information']as$text)repairAssert(str_contains($foreignBody,$text),'Foreign appearance missing: '.$text);
repairAssert(!str_contains($foreignBody,'Wenzel Test')&&!str_contains($foreignBody,'one@example.invalid'),'Wenzel values leaked to foreign notice');
$pdo->exec('DELETE FROM user_roles WHERE user_id=3');$fails(fn()=>$readNotice(actor:3));
$pdo->beginTransaction();try{$readNotice();throw new RuntimeException('Caller transaction accepted');}catch(LogicException){}finally{$pdo->rollBack();}
repairAssert(!$pdo->inTransaction()&&TenantMailTemplateStore::explicitTenant($pdo)===null,'Notice snapshot/context leaked');
echo 'Contact sales notice preparation: '.$noticeComparisons." byte-identical full messages, original sender/reply, accountless contacts, TO/CC/BCC, counters, preferences, tenant/contact/action/account/Sysadmin and portal boundaries; no sends or writes by new service.\n";
