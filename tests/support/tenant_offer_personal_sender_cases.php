<?php
// Executed inside the native workflow fixture, before its finally removes the synthetic DB.
use App\Services\M365ConnectionTokenService as SenderToken;
use App\Services\GraphMailTransport as SenderGraph;
use App\Tenancy\TenantM365SenderAccess as SenderAccess;
use App\Tenancy\TenantOfferPersonalSender as PersonalSender;
use App\Tenancy\PermissionConflict as SenderConflict;
$pdo->exec('ALTER TABLE users ADD reply_to_email VARCHAR(190) NULL');
foreach(['162_m365_multi_accounts_mailboxes.sql','196_m365_mailbox_graph_id.sql'] as $f){
 foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/'.$f)) as $sql){
  if(preg_match('/(?:CREATE TABLE IF NOT EXISTS|ALTER TABLE|UPDATE) user_m365_/', $sql))$pdo->exec($sql);
 }
}
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/383_tenant_m365_sender_grants.sql')) as $sql)$pdo->exec($sql);
$pdo->exec('CREATE TABLE tenant_operation_primary(id INT PRIMARY KEY,tenant_id INT)');$pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,$w)");
$pdo->exec('CREATE TABLE tenant_mail_configuration_binding(id INT PRIMARY KEY,legacy_tenant_id INT,is_active TINYINT)');$pdo->exec("INSERT INTO tenant_mail_configuration_binding VALUES(1,$w,1)");
$pdo->exec('CREATE TABLE tenant_mail_configuration(tenant_id INT PRIMARY KEY,values_json LONGTEXT,revision INT)');
$pdo->prepare('INSERT INTO tenant_mail_configuration VALUES(?,?,1)')->execute([$w,json_encode(['offer_mail_reply_to_mode'=>'user'])]);
$pdo->exec("UPDATE users SET status='active',offer_approval_required=0,email='own@example.invalid',reply_to_email='own-reply@example.invalid' WHERE id=1");
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
$pdo->exec("INSERT INTO user_m365_connections(id,user_id,tenant_id,microsoft_user_id,microsoft_email,display_name,granted_scopes,created_at,updated_at) VALUES(701,1,'entra-A','actor-A','personal@example.invalid','Personal account','Mail.Send Mail.Send.Shared',NOW(),NOW()),(702,2,'entra-A','actor-B','foreign@example.invalid','Foreign account','Mail.Send',NOW(),NOW())");
$pdo->exec("INSERT INTO user_m365_mailboxes(id,connection_id,mailbox_address,display_name,mailbox_type,can_send,created_at,updated_at) VALUES(701,701,'personal@example.invalid','Personal','personal',1,NOW(),NOW()),(702,701,'shared@example.invalid','Shared','shared',1,NOW(),NOW()),(703,702,'foreign@example.invalid','Foreign','personal',1,NOW(),NOW())");
$grant=static function(int $tenant,int $mailbox)use($pdo):void {
 $s=$pdo->prepare('SELECT '.SenderAccess::COLUMNS.' FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id JOIN users u ON u.id=c.user_id WHERE m.id=?');$s->execute([$mailbox]);$row=$s->fetch(PDO::FETCH_ASSOC);
 $pdo->prepare('INSERT INTO tenant_m365_sender_grants(tenant_id,mailbox_id,identity_hash,is_allowed,revision,updated_by) VALUES(?,?,?,1,1,1) ON DUPLICATE KEY UPDATE identity_hash=VALUES(identity_hash),is_allowed=1')->execute([$tenant,$mailbox,SenderAccess::identity($row)]);
};
$grant($w,701);$grant($w,702);$grant($w,703);
$baseSettings=$settings;$baseSettings['archive_bcc']='archive@example.invalid';$baseSettings['reply_to_email']='fixed@example.invalid';
$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($baseSettings),$w]);
$pdo->exec("UPDATE offers SET status='draft',approval_status='not_requested',sent_at=NULL WHERE id=1");
$senderBinary='%PDF-1.7 Personal sender synthetic fixture';$duringPdf=null;
$senderPdf=static function(int $a,int $t,int $o,string $action)use($pdo,$senderBinary,&$duringPdf):array {
 if($duringPdf)$duringPdf();
 return ['binary'=>$senderBinary,'content_hash'=>(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($t,$o)];
};
$senderPackages=new App\Tenancy\TenantOfferCustomerPackage($pdo,$root,$senderPdf);
$senderDelivery=new App\Tenancy\TenantOfferDelivery($pdo,$root,notifications:new App\Tenancy\TenantOfferSentNotification($pdo,$salesTransport),packages:$senderPackages);
$_ENV['APP_ENV']='test';
$senderInput=['to'=>'recipient@example.invalid','subject'=>'Personal sender test','body'=>'Local intercepted transport','sender_mailbox_id'=>'701','cc_email'=>'cc@example.invalid','bcc_email'=>'bcc@example.invalid','reply_to_email'=>'explicit@example.invalid'];
$senderHash=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
$sendPersonal=static function(array $input,?string $request=null)use($senderDelivery,$w,&$senderHash):string{return $senderDelivery->send(1,$w,1,$senderHash,$request??bin2hex(random_bytes(16)),$input);};
$denyPersonal=static function(callable $operation,string $class=DomainException::class)use($pdo):void {
 $before=[count(SenderGraph::$messages),(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_deliveries')->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn()];
 try{$operation();throw new LogicException('Expected personal sender denial');}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected personal sender failure: '.get_class($e).' '.$e->getMessage());}
 $after=[count(SenderGraph::$messages),(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_deliveries')->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn()];
 repairAssert($before===$after,'Denied personal sender created transport, attempt or archive');
};
foreach([null,'',0,'0',-1,'-1','1e3','701x',[],true,701.0,'99999999999999999999'] as $bad)$denyPersonal(fn()=>$sendPersonal(array_replace($senderInput,['sender_mailbox_id'=>$bad])),InvalidArgumentException::class);
$denyPersonal(fn()=>$sendPersonal(array_replace($senderInput,['sender_mailbox_id'=>703])));
$pdo->exec("UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=701");$calls=SenderToken::$calls;$denyPersonal(fn()=>$sendPersonal($senderInput));repairAssert(SenderToken::$calls===$calls,'Revoked grant refreshed token');$grant($w,701);
$disabled=$baseSettings;$disabled['transport']='disabled';$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($disabled),$w]);$denyPersonal(fn()=>$sendPersonal($senderInput));repairAssert(SenderToken::$calls===$calls,'Disabled mail refreshed token');$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($baseSettings),$w]);
SenderToken::$during=fn()=>$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=701');$denyPersonal(fn()=>$sendPersonal($senderInput));SenderToken::$during=null;$grant($w,701);
$duringPdf=fn()=>$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=701');$denyPersonal(fn()=>$sendPersonal($senderInput));$duringPdf=null;$grant($w,701);
$duringPdf=static function()use($pdo,$grant,$w):void{$pdo->exec("UPDATE user_m365_mailboxes SET mailbox_address='changed@example.invalid' WHERE id=701");$grant($w,701);};$denyPersonal(fn()=>$sendPersonal($senderInput),SenderConflict::class);$duringPdf=null;$pdo->exec("UPDATE user_m365_mailboxes SET mailbox_address='personal@example.invalid' WHERE id=701");$grant($w,701);
$pdo->exec("CREATE TRIGGER reject_personal_preparation BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic preparation audit failure'");$denyPersonal(fn()=>$sendPersonal($senderInput),PDOException::class);$pdo->exec('DROP TRIGGER reject_personal_preparation');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM user_m365_mail_preferences')->fetchColumn()===0,'Failed preparation changed last sender');
$request=bin2hex(random_bytes(16));repairAssert($sendPersonal($senderInput,$request)==='sent','Personal PDF delivery failed');
[$sentMail,$sentSender]=SenderGraph::$messages[0];repairAssert($sentMail->fromEmail==='personal@example.invalid'&&$sentMail->replyTo==='explicit@example.invalid'&&$sentMail->tenantId===$w,'Personal sender/reply/tenant lost');
repairAssert($sentMail->cc==='cc@example.invalid'&&$sentMail->bcc==='bcc@example.invalid, archive@example.invalid'&&$sentMail->attachments[0]['content']===$senderBinary,'Personal delivery changed envelope/PDF');
repairAssert($sentSender['access_token']==='SYNTHETIC-1-701'&&(int)$sentSender['id']===701,'Graph chose another OAuth identity');
repairAssert((int)$pdo->query('SELECT last_sender_mailbox_id FROM user_m365_mail_preferences WHERE user_id=1')->fetchColumn()===701,'Last sender preference not retained');
$s=$pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE action_code='pdf.send.prepared' AND request_key=?");$s->execute([substr(hash('sha256','pdf.send.prepared:'.$request),0,32)]);$proof=json_decode($s->fetchColumn(),true,512,JSON_THROW_ON_ERROR);repairAssert($proof['request_key']===$request&&$proof['sender']['mailbox_id']===701&&!str_contains(json_encode($proof),'SYNTHETIC-'),'Sender proof missing or token persisted');
$calls=SenderToken::$calls;$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=701');repairAssert($sendPersonal($senderInput,$request)==='sent'&&count(SenderGraph::$messages)===1&&SenderToken::$calls===$calls,'Replay resent or refreshed token');
$denyPersonal(fn()=>$sendPersonal(array_replace($senderInput,['sender_mailbox_id'=>702]),$request),SenderConflict::class);$grant($w,701);
// The global Sysadmin exception removes only the tenant grant/membership requirement.
$senderHash=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=701');
$pdo->exec('INSERT INTO user_roles VALUES(1,90)');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
repairAssert($sendPersonal($senderInput)==='sent'&&count(SenderGraph::$messages)===2,'Sysadmin own mailbox without active membership/grant failed');
$denyPersonal(fn()=>$sendPersonal(array_replace($senderInput,['sender_mailbox_id'=>703])));
$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');
$denyPersonal(fn()=>$sendPersonal($senderInput));
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$grant($w,701);
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$calls=SenderToken::$calls;$denyPersonal(fn()=>$sendPersonal($senderInput));repairAssert(SenderToken::$calls===$calls,'Locked account refreshed token');$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$denyPersonal(fn()=>$senderDelivery->send(1,$g,1,$senderHash,bin2hex(random_bytes(16)),$senderInput));
// Reply policy and identity binding use the same native tables and actual prepared messages.
$personalService=new PersonalSender($pdo);$token=$personalService->token(1,$w,701);
$replyInput=new App\Services\MailMessage('recipient@example.invalid','Reply test','Body','','','');
foreach(['user'=>'own-reply@example.invalid','fixed'=>'fixed@example.invalid','empty'=>''] as $mode=>$reply){
 $pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([json_encode(['offer_mail_reply_to_mode'=>$mode]),$w]);
 $pdo->beginTransaction();try{$prepared=$personalService->prepare(1,$w,$replyInput,$token);repairAssert($prepared['message']->replyTo===$reply,'Reply mode '.$mode.' changed');}finally{$pdo->rollBack();}
}
$pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active TINYINT)');
$pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=0');
$pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('offer_mail_reply_to_mode','fixed',1),('offer_mail_reply_to_email','legacy-fixed@example.invalid',1) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),is_active=1");
$pdo->beginTransaction();try{repairAssert($personalService->prepare(1,$w,$replyInput,$token)['message']->replyTo==='legacy-fixed@example.invalid','Legacy Wenzel fixed reply changed');}finally{$pdo->rollBack();}
$grant($g,701);$pdo->prepare('INSERT INTO tenant_mail_settings VALUES(?,?,NULL)')->execute([$g,json_encode($baseSettings)]);
$otherToken=$personalService->token(1,$g,701);$pdo->beginTransaction();try{repairAssert($personalService->prepare(1,$g,$replyInput,$otherToken)['message']->replyTo==='own-reply@example.invalid','Another tenant inherited legacy fixed reply');}finally{$pdo->rollBack();}
$pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=1');
$pdo->exec("UPDATE user_m365_mailboxes SET reply_to_address='mailbox-reply@example.invalid' WHERE id=701");$pdo->beginTransaction();try{repairAssert($personalService->prepare(1,$w,$replyInput,$token)['message']->replyTo==='mailbox-reply@example.invalid','Mailbox reply priority changed');}finally{$pdo->rollBack();}
$senderHash=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
if(defined('TENANT_OFFER_USER_COPY_TEST'))require __DIR__.'/tenant_offer_user_copy_cases.php';
if(defined('TENANT_OFFER_MAIL_PARTIES_TEST'))require __DIR__.'/tenant_offer_mail_parties_cases.php';
$senderHash=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
SenderGraph::$fail=true;$uncertain=bin2hex(random_bytes(16));repairAssert($sendPersonal($senderInput,$uncertain)==='uncertain','Ambiguous Graph result not retained');$calls=SenderToken::$calls;repairAssert($sendPersonal($senderInput,$uncertain)==='uncertain'&&count(SenderGraph::$messages)===3&&SenderToken::$calls===$calls,'Uncertain Graph resent');SenderGraph::$fail=false;
repairAssert(PersonalSender::payload('old-request',null)==='old-request','Legacy replay hash changed');
echo "Personal PDF sender: explicit identity/Graph, no fallback, rights/identity drift, refresh outside transaction, atomic preparation, unchanged PDF/envelope, reply policies, remembered sender, secret-free audit, sent/uncertain replay passed.\n";
$pdo->exec('DROP TABLE offer_settings');
$_ENV['APP_ENV']='local';
