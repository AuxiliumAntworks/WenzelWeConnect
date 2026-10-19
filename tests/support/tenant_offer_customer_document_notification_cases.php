<?php
declare(strict_types=1);
use App\Tenancy\{TenantOfferCustomerDocumentActions,TenantCustomerDocumentReviewNotification,TenantMailCatalog};
use App\Services\{MailMessage,MailTransport};
require __DIR__.'/CustomerDocumentReviewNotificationReference.php';

final class DocumentReviewRecordingTransport implements MailTransport
{
    public array $messages=[];
    public mixed $duringSend=null;
    public string $result='sent';
    public function send(MailMessage $message): bool {
        $this->messages[]=$message;
        if ($this->duringSend) ($this->duringSend)($message);
        if ($this->result==='throw') throw new RuntimeException('Synthetic remote error; never disclose its details');
        return $this->result==='sent';
    }
}
$_ENV['TENANT_WORKSPACE_UI']='1';
$pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(80),entity_id VARCHAR(100),ip_address VARCHAR(64),user_agent VARCHAR(1000),new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.approval.request',1);INSERT INTO roles VALUES(90,'sysadmin','Sysadmin'),(91,'superadmin','Superadmin');INSERT INTO user_roles VALUES(3,90)");
$pdo->exec("UPDATE users SET status='active' WHERE id=2;INSERT INTO tenant_user_roles VALUES(2,$w,1);INSERT INTO tenant_offer_assignments VALUES($w,1,2)");
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id INT PRIMARY KEY,values_json LONGTEXT,smtp_password_encrypted TEXT) ENGINE=InnoDB');
$mail=TenantMailCatalog::defaults();$mail['transport']='php_mail';$mail['from_email']='wenzel-synthetic@example.invalid';$mail['from_name']='Synthetic Wenzel';$mail['reply_to_email']='reply@example.invalid';$mail['archive_bcc']='archive@example.invalid';
$q=$pdo->prepare('INSERT INTO tenant_mail_settings VALUES(?,?,NULL)');$q->execute([$w,json_encode($mail)]);$foreign=$mail;$foreign['from_email']='foreign@example.invalid';$q->execute([$g,json_encode($foreign)]);
$actions=new TenantOfferCustomerDocumentActions($pdo);$transport=new DocumentReviewRecordingTransport();$service=new TenantCustomerDocumentReviewNotification($pdo,$transport);
$checks=[];$check=static function(bool $ok,string $label)use(&$checks):void{repairAssert($ok,$label);$checks[]=$label;};
$start=static function(array $ids=[1,2,3],string $mode='all',int $actor=1,int $doc=21)use($pdo,$actions,$w,$transport):array {
    $transport->messages=[];$transport->duringSend=null;$transport->result='sent';
    $pdo->prepare('UPDATE customer_documents SET status="draft",public_enabled=0 WHERE id=?')->execute([$doc]);
    $expected=$actions->state($actor,$w,1,$doc,'request_review')['expected'];$request=bin2hex(random_bytes(16));
    return $actions->requestReview($actor,$w,1,$doc,$expected,$request,$ids,$mode)+compact('expected','request');
};
$dispatch=static fn(int $event,int $actor=1,int $tenant=0,int $offer=1,int $doc=21):array=>$service->dispatchReview($actor,$tenant?:$w,$offer,$doc,$event);
$rows=static function(int $event)use($pdo):array{$q=$pdo->prepare('SELECT * FROM tenant_document_review_notifications WHERE review_event_id=? ORDER BY recipient_user_id');$q->execute([$event]);return $q->fetchAll();};
$deny=static function(string $label,callable $call,string $type=DomainException::class)use($check,$state,$pdo,$transport):void{$before=$state();$count=count($transport->messages);$error=null;try{$call();}catch(Throwable $e){$error=$e;}$check($error instanceof $type,$label.' denied');$check(!$pdo->inTransaction()&&$before===$state()&&count($transport->messages)===$count,$label.' unchanged/no transport');};

if(defined('TENANT_CUSTOMER_DOCUMENT_COMPLETION_TEST')){require __DIR__.'/tenant_customer_document_completion_cases.php';return;}

// Both document types and modes preserve the actual deployed content and per-user recipients.
foreach ([21,22] as $doc) foreach (['all','any'] as $mode) {
    $first=$start(mode:$mode,doc:$doc);$event=$first['review_event_id'];
    $check(count($rows($event))===3&&array_unique(array_column($rows($event),'status'))===['pending'],'atomic plan '.$doc.'/'.$mode);
    $data=App\Services\CustomerDocumentService::document($pdo,$doc);ReviewNotificationReferenceTransport::$messages=[];
    (new CustomerDocumentReviewNotificationReference())->notifyInternalUsers($pdo,[3,1,2],$data,'Dokument zur internen Freigabe','Bitte prüfen und entscheiden Sie das Dokument.',true);
    $result=$dispatch($event,doc:$doc);$check(count($result)===3&&count(array_filter($result,fn($v)=>$v==='sent'))===3,'all recipients sent '.$doc.'/'.$mode);
    foreach ($transport->messages as $i=>$message) {
        $expected=ReviewNotificationReferenceTransport::$messages[$i];
        $expected[2]=App\Services\TenantMailTemplateStore::within($pdo,$w,fn()=>App\Services\SystemMailTemplateService::prepare($expected[1],$expected[2],true)[0]);
        $plainLink=preg_replace('/(<a href="http:\/\/127\.0\.0\.1:8088\/system\/documents\/show\?id=[0-9]+") style="[^"]*"/','$1',$message->body);
        $check([$message->to,$message->subject,$plainLink]===array_slice($expected,0,3),'literal deployed message and system frame parity '.$doc.'/'.$mode.'/'.$i);
        $check($message->tenantId===$w&&$message->fromEmail===$mail['from_email']&&$message->replyTo===$mail['reply_to_email']&&$message->bcc===''&&$message->html&&$message->attachments===[],'tenant envelope '.$doc.'/'.$mode.'/'.$i);
    }
    $before=$state();$dispatch($event,doc:$doc);$check(count($transport->messages)===3&&$before===$state(),'confirmed retry no duplicates '.$doc.'/'.$mode);
    $actions->requestReview(1,$w,1,$doc,$first['expected'],$first['request'],[3,2,1,1],$mode);
    $check($before===$state(),'workflow replay retains exact plan '.$doc.'/'.$mode);
}
$pdo->exec("UPDATE users SET email='' WHERE id=2");$first=$start();$event=$first['review_event_id'];$check($rows($event)[1]['status']==='skipped'&&$rows($event)[1]['reason']==='invalid_email','invalid address skipped without rejecting review');$dispatch($event);$check(count($transport->messages)===2,'other recipients still sent');$pdo->exec("UPDATE users SET email='synthetic@example.invalid' WHERE id=2");

// A missing queue or failed insertion must roll back approvals, document, event and audit together.
foreach (['tenant_document_review_notifications','audit_logs'] as $table) {
    $pdo->exec('UPDATE customer_documents SET status="draft" WHERE id=21');$v=$actions->state(1,$w,1,21,'request_review')['expected'];$request=bin2hex(random_bytes(16));
    $pdo->exec("CREATE TRIGGER fail_notification BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");
    $deny('atomic '.$table,fn()=>$actions->requestReview(1,$w,1,21,$v,$request,[1,2],'all'),PDOException::class);$pdo->exec('DROP TRIGGER fail_notification');
    $ok=$actions->requestReview(1,$w,1,21,$v,$request,[1,2],'all');$check(count($rows($ok['review_event_id']))===2,'retry after rollback '.$table);
}
$pdo->exec('UPDATE customer_documents SET status="draft" WHERE id=21');$v=$actions->state(1,$w,1,21,'request_review')['expected'];
$pdo->exec('RENAME TABLE tenant_document_review_notifications TO saved_notification_queue');
$deny('missing migration',fn()=>$actions->requestReview(1,$w,1,21,$v,bin2hex(random_bytes(16)),[1],'all'),PDOException::class);
$pdo->exec('RENAME TABLE saved_notification_queue TO tenant_document_review_notifications');
foreach (App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/454_customer_document_review_notifications.sql')) as $sql)$pdo->exec($sql);
$check(true,'additive migration repeatable with historical rows');

foreach ([
 ["UPDATE users SET status='locked' WHERE id=2","UPDATE users SET status='active' WHERE id=2",2,'account'],
 ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=$w",2,'membership'],
 ["DELETE FROM tenant_offer_assignments WHERE user_id=2 AND tenant_id=$w AND offer_id=1","INSERT INTO tenant_offer_assignments VALUES($w,1,2)",2,'object assignment'],
 ["INSERT INTO tenant_user_action_overrides VALUES(2,$w,'offers','action.offers.view',0)",'DELETE FROM tenant_user_action_overrides',2,'view grant'],
 ['DELETE FROM user_roles WHERE user_id=3','INSERT INTO user_roles VALUES(3,90)',3,'global role'],
 ["UPDATE users SET status='locked' WHERE id=3","UPDATE users SET status='active' WHERE id=3",3,'global account'],
 ['UPDATE user_roles SET role_id=91 WHERE user_id=3','UPDATE user_roles SET role_id=90 WHERE user_id=3',3,'Superadmin is not global']
] as [$change,$restore,$userId,$label]) {
    $event=$start([$userId])['review_event_id'];$pdo->exec($change);$result=$dispatch($event);
    $check(array_values($result)===['skipped']&&count($transport->messages)===0&&$rows($event)[0]['reason']==='recipient_access_revoked','recipient recheck '.$label);$pdo->exec($restore);
}
$event=$start([2,3])['review_event_id'];$dispatch($event);$check(count($transport->messages)===2,'view-only user and unassigned global Sysadmin eligible');
$event=$start([2],actor:3)['review_event_id'];$dispatch($event,actor:3);$row=$rows($event)[0];$check((int)$row['actor_id']===3&&(int)$row['claimed_by']===3&&$row['status']==='sent','global actor recorded without membership');
foreach (['view','documents.view','documents.approval.request'] as $right) {
    $event=$start([2])['review_event_id'];$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$right',0)");$deny('caller '.$right,fn()=>$dispatch($event));$pdo->exec('DELETE FROM tenant_user_action_overrides');
}
$event=$start([2])['review_event_id'];$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny('caller account revoked',fn()=>$dispatch($event));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$event=$start([2],actor:3)['review_event_id'];$pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('caller global role revoked',fn()=>$dispatch($event,actor:3));$pdo->exec('INSERT INTO user_roles VALUES(3,90)');
$event=$start([2])['review_event_id'];foreach ([[1,$g,1,21],[1,$w,3,21],[1,$w,1,23],[1,$w,1,24],[1,$w,1,25]] as [$a,$t,$o,$d])$deny("wrong scope $a/$t/$o/$d",fn()=>$dispatch($event,$a,$t,$o,$d));
foreach ([['TENANT_OFFER_READS','0'],['TENANT_WORKSPACE_UI','0'],['APP_ENV','production']] as [$key,$value]){$old=$_ENV[$key];$_ENV[$key]=$value;$deny('gate '.$key,fn()=>$dispatch($event));$_ENV[$key]=$old;}
$pdo->beginTransaction();$caught=false;try{$dispatch($event);}catch(LogicException){$caught=true;}$check($caught&&$pdo->inTransaction(),'caller transaction preserved');$pdo->rollBack();

foreach (["UPDATE customer_documents SET status='approved' WHERE id=21","UPDATE customer_document_approvals SET status='approved' WHERE document_id=21 AND approver_user_id=2"] as $change) {$event=$start([2])['review_event_id'];$pdo->exec($change);$dispatch($event);$check($rows($event)[0]['status']==='skipped'&&count($transport->messages)===0,'completed review never notified');}
$old=$start([2])['review_event_id'];$new=$start([2])['review_event_id'];$dispatch($old);$check($rows($old)[0]['status']==='skipped'&&count($transport->messages)===0,'old pending message cannot revive in new round');$dispatch($new);$check(count($transport->messages)===1,'new round notified once');
foreach ([['users',"UPDATE users SET email='changed@example.invalid' WHERE id=2","UPDATE users SET email='synthetic@example.invalid' WHERE id=2"],['document',"UPDATE customer_documents SET subject='Changed after request' WHERE id=21","UPDATE customer_documents SET subject='Begleitung' WHERE id=21"],['stored body',"UPDATE tenant_document_review_notifications SET body=CONCAT(body,'tampered') WHERE status='pending'",'UPDATE users SET id=id WHERE id=999999']] as [$label,$change,$restore]) {
    $event=$start([2])['review_event_id'];$pdo->exec($change);$dispatch($event);$check($rows($event)[0]['status']==='failed'&&$rows($event)[0]['reason']==='message_changed'&&count($transport->messages)===0,'changed '.$label.' blocked');$pdo->exec($restore);
}
$event=$start([2])['review_event_id'];$pdo->exec('DELETE FROM tenant_document_review_notifications WHERE review_event_id='.$event);$deny('incomplete/historical plan not reconstructed',fn()=>$dispatch($event));
$event=$start([2])['review_event_id'];$before=$state();$result=(new TenantCustomerDocumentReviewNotification($pdo))->dispatchReview(1,$w,1,21,$event);$check(array_values($result)===['blocked']&&$before===$state(),'local default blocks transport before claim');
$event=$start([2])['review_event_id'];$pdo->exec('DELETE FROM tenant_mail_settings WHERE tenant_id='.$w);$dispatch($event);$check($rows($event)[0]['status']==='failed'&&$rows($event)[0]['reason']==='sender_unavailable'&&count($transport->messages)===0,'missing own mail settings never fall back to foreign/global');$q=$pdo->prepare('INSERT INTO tenant_mail_settings VALUES(?,?,NULL)');$q->execute([$w,json_encode($mail)]);

// At-most-one transport invocation, including re-entry through a second connection while sending.
$writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$writer->exec('SET SESSION innodb_lock_wait_timeout=1');
$event=$start([2])['review_event_id'];$secondTransport=new DocumentReviewRecordingTransport();$second=new TenantCustomerDocumentReviewNotification($writer,$secondTransport);$nested=[];
$transport->duringSend=static function()use($pdo,$writer,$second,$w,$event,&$nested,$check):void{$check(!$pdo->inTransaction(),'network call after commit');$nested=$second->dispatchReview(1,$w,1,21,$event);$check(array_values($nested)===['sending'],'second connection sees durable claim');};
$dispatch($event);$check(count($transport->messages)===1&&count($secondTransport->messages)===0&&$rows($event)[0]['status']==='sent','concurrent dispatcher never duplicates');
foreach (['false','throw'] as $failure) {$event=$start([2,3])['review_event_id'];$transport->result=$failure;$dispatch($event);$check(array_column($rows($event),'status')===['uncertain','pending']&&count($transport->messages)===1,'transport '.$failure.' stops following recipients');$dispatch($event);$check(count($transport->messages)===1,'transport '.$failure.' never auto-retried');}
$event=$start([1,2,3])['review_event_id'];$transport->duringSend=static function()use($transport):void{if(count($transport->messages)===2)$transport->result='false';};$dispatch($event);$check(array_column($rows($event),'status')===['sent','uncertain','pending'],'partial failure retains confirmed first and unsent last');$dispatch($event);$check(count($transport->messages)===2,'partial retry neither resends nor bypasses uncertain');
$event=$start([2])['review_event_id'];$pdo->exec("CREATE TRIGGER fail_claim BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.event_type='customer_document.review_notification' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic claim audit failure'; END IF; END");$deny('claim audit failure',fn()=>$dispatch($event),PDOException::class);$pdo->exec('DROP TRIGGER fail_claim');$dispatch($event);$check($rows($event)[0]['status']==='sent','retry after uncommitted claim allowed');
$event=$start([2])['review_event_id'];$transport->duringSend=static function()use($writer):void{$writer->exec("CREATE TRIGGER fail_receipt BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic receipt failure'");};$dispatch($event);$check($rows($event)[0]['status']==='sending','lost receipt retains durable sending');$pdo->exec('DROP TRIGGER fail_receipt');$dispatch($event);$check(count($transport->messages)===1,'lost receipt is not resent');

// Revocation cannot slip between authorization read and the committed claim.
$event=$start([2])['review_event_id'];$blocked=false;$pdo->beforePrepare=static function(string $sql)use($pdo,$writer,&$blocked):void{if(!str_starts_with($sql,'UPDATE tenant_document_review_notifications SET status="sending"'))return;$pdo->beforePrepare=null;try{$writer->exec("UPDATE users SET status='locked' WHERE id=2");}catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}};
$dispatch($event);$check($blocked&&count($transport->messages)===1,'recipient account held until durable claim');
$event=$start([2])['review_event_id'];$pdo->beforePrepare=static function(string $sql)use($pdo,$writer):void{if(!str_starts_with($sql,'SELECT d.*,c.name customer_name'))return;$pdo->beforePrepare=null;$writer->exec("UPDATE users SET status='locked' WHERE id=2");};$dispatch($event);$check($rows($event)[0]['status']==='skipped'&&count($transport->messages)===0,'revocation before authorization prevents transport');$pdo->exec("UPDATE users SET status='active' WHERE id=2");
// Full tenant system-mail frame, disabled wrapper, neutral context restoration and inline-image MIME.
$ownConfig=['system_mail_template_footer'=>'Own tenant footer','system_mail_template_logo_url'=>'','system_mail_template_primary'=>'#82BC21'];
$foreignConfig=['system_mail_template_footer'=>'Foreign tenant footer','system_mail_template_logo_url'=>'','system_mail_template_primary'=>'#345678'];
$q=$pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json) VALUES(?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json)');$q->execute([$w,json_encode($ownConfig)]);$q->execute([$g,json_encode($foreignConfig)]);
$event=$start([2])['review_event_id'];
App\Services\TenantMailTemplateStore::within($pdo,$g,function()use($dispatch,$event,$pdo,$g,$check):void{$dispatch($event);$check(App\Services\TenantMailTemplateStore::explicitTenant($pdo)===$g,'outer template context restored');});
$message=$transport->messages[0];$check(str_contains($message->body,'Own tenant footer')&&!str_contains($message->body,'Foreign tenant footer')&&$message->format==='attachments','own full frame despite foreign outer context and original MIME format');
$pdo->exec('UPDATE customer_documents SET status="draft" WHERE id=23');$v=$actions->state(3,$g,4,23,'request_review')['expected'];$result=$actions->requestReview(3,$g,4,23,$v,bin2hex(random_bytes(16)),[3],'any');$transport->messages=[];$dispatch($result['review_event_id'],3,$g,4,23);$message=$transport->messages[0];
$check($message->fromEmail==='foreign@example.invalid'&&str_contains($message->body,'Foreign tenant footer')&&!str_contains($message->body,'Own tenant footer')&&str_contains($message->body,'#345678'),'second tenant uses only its sender, frame and button color');
foreach (['mail_template_binding','tenant_mail_configuration_binding'] as $binding) {
    $pdo->exec('UPDATE customer_documents SET status="draft" WHERE id=21');$v=$actions->state(1,$w,1,21,'request_review')['expected'];$pdo->exec('UPDATE '.$binding.' SET is_active=0');
    $deny('inactive '.$binding,fn()=>$actions->requestReview(1,$w,1,21,$v,bin2hex(random_bytes(16)),[2],'all'));$pdo->exec('UPDATE '.$binding.' SET is_active=1');
}
$ownConfig['system_mail_template_enabled']='0';$pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([json_encode($ownConfig),$w]);$event=$start([2])['review_event_id'];$dispatch($event);$check(!str_contains($transport->messages[0]->body,'Own tenant footer')&&str_contains($transport->messages[0]->body,'Bitte prüfen'),'disabled template keeps original inner mail');
$ownConfig['system_mail_template_enabled']='1';$ownConfig['system_mail_template_logo_url']='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6XwAAAABJRU5ErkJggg==';$pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([json_encode($ownConfig),$w]);$event=$start([2])['review_event_id'];$dispatch($event);$message=$transport->messages[0];$check(count($message->attachments)===1&&!str_contains($message->body,'data:image/')&&str_contains($message->body,'cid:'),'existing inline logo extraction retained');$mime=$message->mime(true);$check(str_contains($mime[1],'Content-ID: <')&&str_contains($mime[1],'multipart/related'),'inline logo retained through actual MIME builder');
$ownConfig['system_mail_template_logo_url']='';$pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([json_encode($ownConfig),$w]);
$mail['reply_to_email']='';$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($mail),$w]);$event=$start([2])['review_event_id'];$dispatch($event);$check($transport->messages[0]->replyTo===$mail['from_email'],'empty system reply-to retains from-address fallback');
$event=$start([2])['review_event_id'];$deny('different application PDO',fn()=>$second->dispatchReview(1,$w,1,21,$event),LogicException::class);

// Export actual planned full messages and independently prepared deployed references for browser comparison.
$out=getenv('DOCUMENT_REVIEW_MAIL_FIXTURES');
if($out){repairAssert(str_starts_with($out,'/private/tmp/'),'Private browser fixture directory');if(!is_dir($out))mkdir($out,0770,true);
 foreach(['normal','empty','long'] as $kind)foreach(['all','any'] as $mode){
    $title=$kind==='long'?str_repeat('Ausführlicher synthetischer Dokumenttitel ',4):($kind==='empty'?'':'Begleitbrief zum Angebot');
    $subject=$kind==='long'?'Sonderzeichen <script>alert("escaped")</script> & Grüße':($kind==='empty'?'':'Dokument zur Abstimmung');
    $pdo->prepare('UPDATE customer_documents SET title=?,subject=?,document_date=? WHERE id=21')->execute([$title,$subject,$kind==='empty'?null:'2026-10-16']);
    $event=$start([2],$mode)['review_event_id'];$body=$rows($event)[0]['body'];$data=App\Services\CustomerDocumentService::document($pdo,21);ReviewNotificationReferenceTransport::$messages=[];
    (new CustomerDocumentReviewNotificationReference())->notifyInternalUsers($pdo,[2],$data,'Dokument zur internen Freigabe','Bitte prüfen und entscheiden Sie das Dokument.',true);
    $before=App\Services\TenantMailTemplateStore::within($pdo,$w,fn()=>App\Services\SystemMailTemplateService::prepare('Dokument zur internen Freigabe',ReviewNotificationReferenceTransport::$messages[0][2],true)[0]);
    foreach(['before'=>$before,'after'=>$body] as $label=>$html)file_put_contents($out.'/'.$label.'-'.$kind.'-'.$mode.'.html',$html);
 }
}
$check(!$pdo->inTransaction(),'transaction cleanup');
if(defined('TENANT_OFFER_CUSTOMER_DOCUMENT_HTTP_TEST')){require __DIR__.'/tenant_offer_customer_document_http_cases.php';return;}
if(defined('TENANT_OFFER_CUSTOMER_DOCUMENT_FEEDBACK_TEST')){require __DIR__.'/tenant_offer_customer_document_feedback_cases.php';return;}
echo json_encode(['count'=>count($checks),'passed'=>$checks,'real_mail_sent'=>false,'native_mariadb'=>true,'literal_deployed_message_comparison'=>true,'http_connected'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
