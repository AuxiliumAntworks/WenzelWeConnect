<?php
// Actual tenant mail adapter and real signature renderer; memory transport never contacts mail providers.
$pdo->exec('CREATE TABLE IF NOT EXISTS wenzel_contacts(id INT PRIMARY KEY,name VARCHAR(190),role_title VARCHAR(190),email VARCHAR(190),phone VARCHAR(100),mobile VARCHAR(100),signature_text TEXT,is_active TINYINT,sort_order INT)');
$pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN IF NOT EXISTS signature_text TEXT,ADD COLUMN IF NOT EXISTS sort_order INT DEFAULT 0,ADD COLUMN IF NOT EXISTS role_title VARCHAR(190),ADD COLUMN IF NOT EXISTS mobile VARCHAR(100),ADD COLUMN IF NOT EXISTS phone VARCHAR(100)');
$pdo->exec("INSERT INTO wenzel_contacts(id,name,role_title,email,phone,mobile,is_active,sort_order) VALUES(9797,'Synthetic Contact','Synthetic role','contact@example.test','+43 1 100','+43 660 100',1,0)");
$pdo->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS wenzel_contact_id INT');
$pdo->exec('CREATE TABLE IF NOT EXISTS tenant_company_contacts(tenant_id INT PRIMARY KEY,central_json LONGTEXT)');
$pdo->prepare('INSERT INTO tenant_company_contacts(tenant_id,central_json) VALUES(?,?) ON DUPLICATE KEY UPDATE central_json=VALUES(central_json)')->execute([$g,json_encode(['company_name'=>'Synthetic Global Company','website'=>'https://global.example.test'])]);
$pdo->exec('CREATE TABLE IF NOT EXISTS user_signature_values(user_id INT,field_key VARCHAR(100),value_text TEXT,created_at DATETIME,updated_at DATETIME)');
$pdo->prepare('INSERT INTO user_signature_values(user_id,field_key,value_text,created_at,updated_at) VALUES(1,?,?,NOW(),NOW())')->execute(['name','Synthetic Personal Name']);
$pdo->prepare('INSERT INTO user_signature_values(user_id,field_key,value_text,created_at,updated_at) VALUES(1,?,?,NOW(),NOW())')->execute(['position','Synthetic Personal Role']);
$pdo->prepare('INSERT INTO user_signature_values(user_id,field_key,value_text,created_at,updated_at) VALUES(1,?,?,NOW(),NOW())')->execute(['company','Forbidden Personal Company']);
$pdo->prepare('INSERT INTO user_signature_values(user_id,field_key,value_text,created_at,updated_at) VALUES(1,?,?,NOW(),NOW())')->execute(['url','https://forbidden.example.test']);
$configQuery=$pdo->prepare('SELECT values_json FROM tenant_mail_configuration WHERE tenant_id=?');$configQuery->execute([$g]);$configBefore=$configQuery->fetchColumn();$signatureConfig=json_decode($configBefore,true);
$signatureConfig['offer_mail_signature_logo_url']='https://global.example.test/logo.png';
$signatureConfig['system_mail_template_primary']='#123456';
$pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([json_encode($signatureConfig),$g]);
$signature=new App\Services\LeadTenantSignature($pdo,$g);$values=$signature->user(1);$html=$signature->html($values);
repairAssert($values['name']==='Synthetic Personal Name' && $values['position']==='Synthetic Personal Role','Personal signature fields changed');
repairAssert($values['company']==='Synthetic Global Company' && $values['url']==='https://global.example.test' && $values['logo_url']==='https://global.example.test/logo.png','Company signature fields did not come from Lead tenant');
repairAssert(!str_contains($html,'Forbidden')&&!str_contains($html,'forbidden.example.test')&&!str_contains($html,'Wenzel'),'Signature retained another company');
repairAssert(str_contains($html,'background:#123456;color:#ffffff'),'Dark tenant signature button lost its own color or readable text');
$doc=\Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR,'UTF-8');$links=$doc->getElementsByTagName('a');
foreach($links as $link){
    if(str_starts_with($link->getAttribute('href'),'https://'))repairAssert(str_contains($link->getAttribute('style'),'display:inline-block') && trim($link->textContent)!=='','Signature website did not use a labelled mail button');
    if(str_starts_with($link->getAttribute('href'),'mailto:'))repairAssert(!str_contains($link->getAttribute('style'),'padding:10px'),'Signature email text link changed into a button');
}
$pdo->exec('CREATE TABLE IF NOT EXISTS tenant_design_parameter_profiles(scope_id INT PRIMARY KEY,values_json LONGTEXT)');
$pdo->exec('CREATE TABLE IF NOT EXISTS tenant_design_parameter_assets(sha256 CHAR(64) PRIMARY KEY,mime_type VARCHAR(100))');
$logoHash=str_repeat('a',64);$otherLogoHash=str_repeat('b',64);
$profileRows=$pdo->query('SELECT scope_id,values_json FROM tenant_design_parameter_profiles WHERE scope_id IN (0,'.$g.')')->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=JSON_SET(values_json,?,?) WHERE scope_id=?')->execute(['$."asset:main_logo_mail"',$otherLogoHash,0]);
$pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=JSON_SET(values_json,?,?) WHERE scope_id=?')->execute(['$."asset:main_logo_mail"',$logoHash,$g]);
$pdo->prepare('INSERT INTO tenant_design_parameter_assets(sha256,mime_type) VALUES(?,?),(?,?)')->execute([$logoHash,'image/png',$otherLogoHash,'image/png']);
$designFlag=$_ENV['TENANT_DESIGN_PARAMETERS']??null;$_ENV['TENANT_DESIGN_PARAMETERS']='1';
try{
    $ownLogo=$signature->user(1)['logo_url'];
    repairAssert(str_contains($ownLogo,'tenant='.$g) && str_contains($ownLogo,'v='.$logoHash) && !str_contains($ownLogo,$otherLogoHash),'Personal signature ignored the own company mail logo');
}finally{
    if($designFlag===null)unset($_ENV['TENANT_DESIGN_PARAMETERS']);else $_ENV['TENANT_DESIGN_PARAMETERS']=$designFlag;
    foreach($profileRows as $id=>$valuesJson)$pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute([$valuesJson,$id]);
}
$pdo->exec('UPDATE users SET wenzel_contact_id=9797 WHERE id=1');
$linkedValues=$signature->contactValues($signature->contact(9797));
repairAssert($linkedValues['name']==='Synthetic Personal Name' && $linkedValues['position']==='Synthetic Personal Role' && $linkedValues['company']==='Synthetic Global Company','Linked contact lost personal signature overrides or tenant company');
$pdo->exec('UPDATE users SET wenzel_contact_id=NULL WHERE id=1');
$directSignature=(new App\Services\LeadExternalMailService())->personalSignatureHtml($pdo,1,$g);
repairAssert(str_contains($directSignature,'Synthetic Global Company') && !str_contains($directSignature,'Forbidden'),'Direct Lead signature ignored record tenant');
$scope=new App\Tenancy\NewsletterTenantScope($pdo,$g,1,$w);
$transportFactory=App\Services\LeadMemoryMailTransport::create(...);
$mail=new App\Tenancy\TenantNewsletterMail($scope,$transportFactory);
$contactCampaign=$queued;$contactCampaign['sender_mode']='contact';$contactCampaign['sender_contact_id']=9797;$contactCampaign['sender_snapshot_json']=null;
$identity=$mail->identity($contactCampaign);
repairAssert($identity['mailbox_id']===null && $identity['mail_from_email']==='global-sender@example.test' && $identity['mail_reply_to']==='contact@example.test','Contact borrowed mailbox or lost reply address');
repairAssert(str_contains($identity['signature_html'],'Synthetic Contact') && str_contains($identity['signature_html'],'Synthetic Global Company'),'Contact signature identity lost');
$contactCampaign['sender_snapshot_json']=json_encode($identity);
$message=new App\Services\MailMessage('recipient@example.test','Synthetic contact mail','<p>Body</p>','','','','copy@example.test','manual@example.test',true,[['name'=>'synthetic.txt','mime'=>'text/plain','content'=>'synthetic']],'attachments',$g);
$mail->send($contactCampaign,$message);$sent=end(App\Services\LeadMemoryMailTransport::$messages);
repairAssert($sent['fromEmail']==='global-sender@example.test' && $sent['replyTo']==='contact@example.test' && $sent['tenantId']===$g,'Contact envelope changed');
repairAssert($sent['attachments']===$message->attachments && $sent['bcc']==='manual@example.test, global-archive@example.test','Contact attachments/archive changed');
$userCampaign=$queued;$userCampaign['sender_mode']='user';$userCampaign['sender_user_id']=1;$userCampaign['sender_snapshot_json']=null;
$userIdentity=$mail->identity($userCampaign);$userCampaign['sender_snapshot_json']=json_encode($userIdentity);
repairAssert((int)$userIdentity['mailbox_id']===102 && $userIdentity['signature_values']['name']==='Synthetic Personal Name','Personal selection/signature lost');
$mail->send($userCampaign,$message);$sent=end(App\Services\LeadMemoryMailTransport::$messages);
repairAssert($sent['fromEmail']==='mail102@example.test','Own granted personal mailbox not used');
$png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
$inlineMessage=new App\Services\MailMessage('test@example.test','Synthetic MIME','<html><body><img src="data:image/png;base64,'.$png.'"></body></html>','','','','','',true,$message->attachments,'attachments',$g);
foreach([$contactCampaign,$userCampaign] as $testCampaign){
    $mail->send($testCampaign,$inlineMessage,false);$sent=end(App\Services\LeadMemoryMailTransport::$messages);
    repairAssert($sent['cc']==='' && $sent['bcc']==='' && count($sent['attachments'])===2,'Newsletter test copied archive or lost inline image');
    repairAssert($sent['attachments'][0]===$message->attachments[0] && $sent['attachments'][1]['content']===base64_decode($png),'MIME attachment bytes changed');
    repairAssert(str_contains($sent['body'],'cid:'.$sent['attachments'][1]['content_id']) && !str_contains($sent['body'],'data:image/'),'Inline image not converted by existing content pipeline');
    $mime=(new App\Services\MailMessage(...$sent))->mime(true);
    repairAssert(str_contains($mime[1],$sent['attachments'][1]['content_id']),'Generated MIME omitted inline image');
}
$before=count(App\Services\LeadMemoryMailTransport::$messages);
App\Services\LeadMemoryMailTransport::$beforeTransport=static function()use($pdo,$g):void{$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE tenant_id='.$g.' AND mailbox_id=102');};
try{repairAssert($refused(fn()=>$mail->send($userCampaign,$message)),'Revoked sender sent after preparation');}finally{App\Services\LeadMemoryMailTransport::$beforeTransport=null;$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=1 WHERE tenant_id='.$g.' AND mailbox_id=102');}
repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===$before&&!$pdo->inTransaction(),'Revoked dispatch reached transport or left transaction');
App\Services\LeadMemoryMailTransport::$beforeTransport=static function()use($pdo,$g):void{$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");};
try{repairAssert($refused(fn()=>$mail->send($contactCampaign,$message)),'Revoked Lead write permission sent after preparation');}finally{App\Services\LeadMemoryMailTransport::$beforeTransport=null;$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=3 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");}
repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===$before&&!$pdo->inTransaction(),'Revoked Lead dispatch reached transport or left transaction');
$mail->status(new App\Services\MailMessage('global-status@example.test','Synthetic status','<p>Status</p>','','',''),$userCampaign);
$sent=end(App\Services\LeadMemoryMailTransport::$messages);
repairAssert($sent['fromEmail']==='global-sender@example.test' && $sent['to']==='global-status@example.test' && $sent['tenantId']===$g,'Status borrowed personal sender or another tenant');
$before=count(App\Services\LeadMemoryMailTransport::$messages);
App\Services\LeadMemoryMailTransport::$beforeTransport=static function()use($pdo,$g):void{$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");};
try{repairAssert($refused(fn()=>$mail->status($message,$userCampaign)),'Status ignored revoked Lead access after preparation');}finally{App\Services\LeadMemoryMailTransport::$beforeTransport=null;$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=3 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");}
repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===$before,'Revoked status reached transport');
$preview=['recipient_mode'=>'system','tenant_id'=>$w,'direct_recipients'=>'recipient@example.test','direct_recipient_context'=>[['workflow'=>'company_presentation']]];
repairAssert($policy->tenant($preview)===$w,'Unsaved presentation preview lost Wenzel binding');
repairAssert(($otherCombined->senderOptions(1,$preview)['tenantSender']??false)===true,'Unsaved Wenzel preview used legacy signature');
require __DIR__.'/lead_newsletter_completion_cases.php';
$foreign=$userCampaign;$foreign['sender_user_id']=2;$foreign['sender_snapshot_json']=null;
repairAssert($refused(fn()=>$mail->send($foreign,$message)),'Other user personal sender borrowed');
$pdo->beginTransaction();
try{repairAssert($refused(fn()=>$mail->send($contactCampaign,$message)),'External dispatch accepted open transaction');}finally{$pdo->rollBack();}
$pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([$configBefore,$g]);
echo "Lead newsletter mail: own personal mailbox, contact system sender/reply, tenant company signature, attachments/archive and live sender revocation passed with memory delivery.\n";
