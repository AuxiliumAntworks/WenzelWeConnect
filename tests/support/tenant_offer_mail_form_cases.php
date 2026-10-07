<?php
use App\Tenancy\{TenantOfferMailForm,TenantOfferMailPageData,TenantOfferMailParties,TenantOfferMailReadSnapshot};
$resetDispatch();
if(!App\Core\DatabaseSchema::hasColumn($pdo,'customers','customer_logo_path'))$pdo->exec('ALTER TABLE customers ADD customer_logo_path VARCHAR(255) NULL');
$pdo->exec("CREATE TABLE IF NOT EXISTS offer_mail_log(id BIGINT PRIMARY KEY,offer_id INT,sent_by INT,created_at DATETIME,to_email VARCHAR(254),subject VARCHAR(255),status VARCHAR(30),from_email VARCHAR(254),reply_to_email VARCHAR(254),error_message TEXT)");
$pdo->exec("INSERT INTO offer_mail_log VALUES(90001,1,1,'2026-01-01','original@example.invalid','Historical subject','sent','old-sender@example.invalid','old-reply@example.invalid',''),(90002,4,1,'2026-01-02','foreign@example.invalid','Foreign history','sent','','','')");
$secret=str_repeat('s',64);$workspace=str_repeat('a',32);$pageReader=new TenantOfferMailPageData($pdo);
$before=$databaseState();$page=$pageReader->data(1,$w,1,$workspace,$secret);
repairAssert($databaseState()===$before,'Page capture mutated database');
repairAssert($page['error']===''&&$page['mailMode']==='pdf'&&$page['toDefault']!==''&&$page['subjectDefault']!==''&&$page['bodyDefault']!=='','Form fields missing');
$parties=(new TenantOfferMailParties($pdo))->data(1,$w,1);
foreach(['offer','toDefault','ccDefault','senderOptions','senderSelected']as$field)repairAssert($page[$field]===$parties[$field],'Party field mismatch '.$field);
repairAssert(str_contains(json_encode($page['logs']),'old-sender@example.invalid')&&!str_contains(json_encode($page['logs']),'foreign@example.invalid'),'Stored/foreign history mismatch');
try{(new TenantOfferMailParties($pdo))->inSnapshot(1,$w,1);throw new RuntimeException('Unowned snapshot accepted');}catch(LogicException){}
$posted=$page['mailForm']+['offer_id'=>'1','to_email'=>'form-recipient@example.invalid','subject'=>'Edited form subject','body'=>'<p>Edited form body</p>','sender_mailbox_id'=>'801','cc_email'=>'cc@example.invalid','reply_to_email'=>'reply@example.invalid'];
$request=TenantOfferMailForm::request(1,$w,1,$workspace,$secret,$posted);
repairAssert($request['input']['to']===$posted['to_email']&&!isset($request['input']['to_email']),'Recipient field translation wrong');
$beforeCount=$dispatchCount();repairAssert($dispatch->sendComposed(1,$w,1,$request['expected'],$request['request'],$request['input'])==='sent','Form-to-delivery failed');
repairAssert($dispatchCount()===$beforeCount+1&&$dispatchTransport->messages[$beforeCount]->to==='form-recipient@example.invalid','Form recipient changed');
repairAssert($dispatch->sendComposed(1,$w,1,$request['expected'],$request['request'],$request['input'])==='sent'&&$dispatchCount()===$beforeCount+1,'Repeated form sent twice');
$reload=$pageReader->data(1,$w,1,$workspace,$secret);$latest=array_values(array_filter($reload['logs'],fn($r)=>$r['subject']==='Edited form subject'));
repairAssert(count($latest)===1&&$latest[0]['from_email']==='personal@example.invalid'&&$latest[0]['reply_to_email']==='reply@example.invalid'&&$latest[0]['status']==='sent','Reload lost recorded sender/result');
// The approved clarification link must follow live authority; status remains truthful without it.
$deliveryId=(int)$latest[0]['id'];$pdo->prepare("UPDATE tenant_offer_deliveries SET status='uncertain' WHERE id=?")->execute([$deliveryId]);
$history=static fn(int $a=1):array=>TenantOfferMailReadSnapshot::run($pdo,$a,$w,1,'pdf.send',fn()=>(new App\Tenancy\TenantOfferMailHistory($pdo))->inSnapshot($a,$w,1));
$attempt=static fn(array $rows):array=>array_values(array_filter($rows,fn($r)=>($r['source']??'')==='tenant_pdf'&&(int)$r['id']===$deliveryId))[0];
repairAssert(isset($attempt($history())['reconcile_url']),'Authorized clarification link missing');
$pdo->prepare("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=? AND scope_code='offers.delivery.reconcile'")->execute([$w]);
repairAssert(!isset($attempt($history())['reconcile_url'])&&$attempt($history())['status']==='uncertain','Clarification permission bypass or false status');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(3,90)');
repairAssert(isset($attempt($history(3))['reconcile_url']),'Sysadmin clarification restricted');
$pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');
$pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(?,?,'offers.delivery.reconcile',3)")->execute([1,$w]);
$pdo->prepare("UPDATE tenant_offer_deliveries SET status='sent' WHERE id=?")->execute([$deliveryId]);
$reject=static function(callable $f):void{try{$f();throw new RuntimeException('Invalid form accepted');}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict){}};
$reject(fn()=>TenantOfferMailForm::request(2,$w,1,$workspace,$secret,$posted));
$reject(fn()=>TenantOfferMailForm::request(1,$g,1,$workspace,$secret,$posted));
$reject(fn()=>TenantOfferMailForm::request(1,$w,2,$workspace,$secret,$posted));
$reject(fn()=>TenantOfferMailForm::request(1,$w,1,'changed-workspace',$secret,$posted));
foreach(['context','signature','offer_id','to_email','subject','body']as$field){$bad=$posted;$bad[$field]=[];$reject(fn()=>TenantOfferMailForm::request(1,$w,1,$workspace,$secret,$bad));}
$bad=$posted;$bad['signature']=str_repeat('0',64);$reject(fn()=>TenantOfferMailForm::request(1,$w,1,$workspace,$secret,$bad));
$expired=App\Tenancy\PermissionFormContext::sign(['actor'=>1,'expires'=>1],$secret)+$posted;$reject(fn()=>TenantOfferMailForm::request(1,$w,1,$workspace,$secret,$expired));
$resetDispatch();$stale=$pageReader->data(1,$w,1,$workspace,$secret);$r=TenantOfferMailForm::request(1,$w,1,$workspace,$secret,$stale['mailForm']+array_diff_key($posted,$page['mailForm']));$beforeCount=$dispatchCount();
$other->exec("UPDATE offers SET title='Changed after form opened' WHERE id=1");
try{$dispatch->sendComposed(1,$w,1,$r['expected'],$r['request'],$r['input']);throw new RuntimeException('Stale form sent');}catch(App\Tenancy\PermissionConflict){}finally{$pdo->prepare('UPDATE offers SET title=? WHERE id=1')->execute([$oldTitle]);}
repairAssert($dispatchCount()===$beforeCount,'Stale form reached transport');
$deny('pdf.send');$reject(fn()=>$pageReader->data(1,$w,1,$workspace,$secret));$restore('pdf.send');
// Preserve a deterministic page contract for the browser/HTML comparison (synthetic data only).
$resetDispatch();$visual=$pageReader->data(1,$w,1,$workspace,$secret);if(is_dir(dirname(__DIR__,2).'/evidence'))file_put_contents(dirname(__DIR__,2).'/evidence/form-page.json',json_encode($visual,JSON_THROW_ON_ERROR));
echo "Mail form: one read-only snapshot, existing values/selection, signed actor/tenant/object/workspace binding, submitted field translation, actual composed delivery/archive/reload, immutable historical sender, no cross-tenant logs, stale/forged/expired rejection and replay passed.\n";
