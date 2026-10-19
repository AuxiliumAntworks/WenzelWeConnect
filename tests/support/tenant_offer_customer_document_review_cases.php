<?php
declare(strict_types=1);
use App\Tenancy\{TenantOfferCustomerDocumentActions,TenantOfferCustomerDocumentPage,TenantOfferCustomerDocumentForm,PermissionConflict};
require __DIR__.'/CustomerDocumentReviewReference.php';
$_ENV['TENANT_WORKSPACE_UI']='1';
$pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(80),entity_id VARCHAR(100),ip_address VARCHAR(64),user_agent VARCHAR(1000),new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.approval.request',1);INSERT INTO roles VALUES(90,'sysadmin','Sysadmin'),(91,'superadmin','Superadmin');INSERT INTO user_roles VALUES(3,90)");
$service=new TenantOfferCustomerDocumentActions($pdo);$checks=[];
$check=static function(bool $ok,string $label)use(&$checks):void{repairAssert($ok,$label);$checks[]=$label;};
$version=static fn(int $actor=1,int $doc=21):string=>$service->state($actor,$w,1,$doc,'request_review')['expected'];
$apply=static fn(string $v,string $request,array $ids=[1,3],string $mode='all',int $actor=1,int $tenant=0,int $offer=1,int $doc=21):array=>$service->requestReview($actor,$tenant?:$w,$offer,$doc,$v,$request,$ids,$mode,'192.0.2.1','Synthetic review request');
$deny=static function(string $label,callable $call,string $class=DomainException::class)use($pdo,$state,$check):void{$before=$state();$error=null;try{$call();}catch(Throwable $e){$error=$e;}$check($error instanceof $class,$label.' denied');$check(!$pdo->inTransaction()&&$before===$state(),$label.' no partial changes');};
$reset=static function(string $status='draft',int $doc=21)use($pdo):void{$pdo->prepare('UPDATE customer_documents SET status=?,public_enabled=1,public_token=CONCAT("unchanged-token-",id),updated_by=NULL,updated_at="2026-10-16 08:00:00" WHERE id=?')->execute([$status,$doc]);};
$normalized=static function(int $doc)use($pdo):array{
 $row=$pdo->query('SELECT * FROM customer_documents WHERE id='.$doc)->fetch();unset($row['updated_at']);
 $approvals=$pdo->query('SELECT approver_user_id,status,comment,decided_at FROM customer_document_approvals WHERE document_id='.$doc.' ORDER BY id')->fetchAll();
 $meta=json_decode($pdo->query('SELECT metadata_json FROM customer_document_events WHERE document_id='.$doc.' ORDER BY id DESC LIMIT 1')->fetchColumn()?:'{}',true);
 return [$row,$approvals,array_intersect_key($meta,array_flip(['approver_user_ids','approval_mode']))];
};
foreach([21,22] as $doc)foreach(['draft','rejected'] as $status)foreach(['all','any'] as $mode){
 $reset($status,$doc);$row=$pdo->query('SELECT * FROM customer_documents WHERE id='.$doc)->fetch();
 // Run the literal deployed branch in a save/restore fixture; its own commit is retained.
 $oldApprovals=$pdo->query('SELECT * FROM customer_document_approvals WHERE document_id='.$doc)->fetchAll();
 customerDocumentReviewReference($pdo,$doc,1,['approver_user_ids'=>[3,1,3],'approval_mode'=>$mode]);$expected=$normalized($doc);
 $restore=$pdo->prepare('UPDATE customer_documents SET '.implode(',',array_map(fn($k)=>'`'.$k.'`=?',array_keys($row))).' WHERE id=?');$restore->execute([...array_values($row),$doc]);
 $pdo->exec('DELETE FROM customer_document_approvals WHERE document_id='.$doc);
 foreach($oldApprovals as $a){$q=$pdo->prepare('INSERT INTO customer_document_approvals VALUES('.implode(',',array_fill(0,count($a),'?')).')');$q->execute(array_values($a));}
 $v=$version(doc:$doc);$result=$apply($v,bin2hex(random_bytes(16)),[3,1,3],$mode,doc:$doc);$actual=$normalized($doc);
 $check($actual===$expected,'deployed database parity '.$doc.'/'.$status.'/'.$mode);
 $check(!$result['already_applied']&&$result['status']==='internal_review'&&$result['review_event_id']>0,'stable review event '.$doc.'/'.$status.'/'.$mode);
}
$reset();$v=$version();$request=bin2hex(random_bytes(16));$first=$apply($v,$request,[3,1]);$before=$state();$retry=$apply($v,$request,[1,3,1]);
$check($retry['already_applied']&&$retry['review_event_id']===$first['review_event_id']&&$state()===$before,'same set retry returns original event without replacing approvals');
$pdo->exec("UPDATE customer_document_approvals SET status='approved',comment='Real later decision' WHERE document_id=21 AND approver_user_id=1;UPDATE customer_documents SET status='approved' WHERE id=21");$before=$state();$retry=$apply($v,$request);
$check($retry['status']==='approved'&&$retry['review_event_id']===$first['review_event_id']&&$state()===$before,'retry never restarts later completed review');
$deny('changed selection on retry',fn()=>$apply($v,$request,[1]),PermissionConflict::class);
$deny('changed mode on retry',fn()=>$apply($v,$request,[1,3],'any'),PermissionConflict::class);
$deny('different request stale form',fn()=>$apply($v,bin2hex(random_bytes(16))),PermissionConflict::class);
foreach(['internal_review','approved','released','revoked'] as $status){$reset($status);$v=$version();$deny('source status '.$status,fn()=>$apply($v,bin2hex(random_bytes(16))));}
$reset();$v=$version();
foreach([[],[0],[-1],['1x'],['01'],[true],[1.2],[[]],[str_repeat('9',30)]] as $ids)$deny('malformed selection '.json_encode($ids),fn()=>$apply($v,bin2hex(random_bytes(16)),$ids),InvalidArgumentException::class);
foreach(['','invalid','ALL'] as $mode)$deny('invalid mode '.$mode,fn()=>$apply($v,bin2hex(random_bytes(16)),[1],$mode),InvalidArgumentException::class);
$deny('generic action cannot omit reviewers',fn()=>$service->apply(1,$w,1,21,'request_review',$v,bin2hex(random_bytes(16))),InvalidArgumentException::class);
$deny('locked selected reviewer',fn()=>$apply($v,bin2hex(random_bytes(16)),[1,2]));
$pdo->exec("UPDATE users SET status='active' WHERE id=2");$deny('membership without rights',fn()=>$apply($v,bin2hex(random_bytes(16)),[2]));
$pdo->exec("INSERT INTO tenant_user_roles VALUES(2,$w,1)");$deny('rights without concrete offer access',fn()=>$apply($v,bin2hex(random_bytes(16)),[2]));
$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,1,2)");
$apply($v,bin2hex(random_bytes(16)),[2]);$check((int)$pdo->query('SELECT approver_user_id FROM customer_document_approvals WHERE document_id=21')->fetchColumn()===2,'offer access is sufficient without approval action grant');
foreach([
 ['reviewer account',"UPDATE users SET status='locked' WHERE id=2","UPDATE users SET status='active' WHERE id=2"],
 ['reviewer membership',"UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=$w"],
 ['reviewer assignment',"DELETE FROM tenant_offer_assignments WHERE user_id=2 AND tenant_id=$w AND offer_id=1","INSERT INTO tenant_offer_assignments VALUES($w,1,2)"],
 ['reviewer view right',"INSERT INTO tenant_user_action_overrides VALUES(2,$w,'offers','action.offers.view',0)",'DELETE FROM tenant_user_action_overrides'],
 ['global reviewer role','DELETE FROM user_roles WHERE user_id=3','INSERT INTO user_roles VALUES(3,90)'],
 ['global reviewer account',"UPDATE users SET status='locked' WHERE id=3","UPDATE users SET status='active' WHERE id=3"],
 ['Superadmin reviewer','UPDATE user_roles SET role_id=91 WHERE user_id=3','UPDATE user_roles SET role_id=90 WHERE user_id=3']
] as [$label,$change,$restore]){
 $reset();$v=$version();$pdo->exec($change);$deny($label,fn()=>$apply($v,bin2hex(random_bytes(16)),[2,3]));$pdo->exec($restore);
}
foreach(['view','documents.view','documents.approval.request'] as $right){$reset();$v=$version();$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$right',0)");$deny('actor right '.$right,fn()=>$apply($v,bin2hex(random_bytes(16))));$pdo->exec('DELETE FROM tenant_user_action_overrides');}
$reset();$v=$version(actor:3);$apply($v,bin2hex(random_bytes(16)),[1],actor:3);$check((int)$pdo->query('SELECT updated_by FROM customer_documents WHERE id=21')->fetchColumn()===3,'global actor without membership records actual identity');
$reset();$v=$version(actor:3);$pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('global actor role revoked',fn()=>$apply($v,bin2hex(random_bytes(16)),[1],actor:3));$pdo->exec('INSERT INTO user_roles VALUES(3,90)');
$reset();$v=$version(actor:3);$pdo->exec("DELETE FROM tenant_offer_assignments WHERE user_id=2 AND tenant_id=$w AND offer_id=1");$deny('global actor cannot bypass reviewer offer access',fn()=>$apply($v,bin2hex(random_bytes(16)),[2],actor:3));$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,1,2)");
$reset();$v=$version();foreach([[1,$g,1,21],[1,$w,3,21],[1,$w,1,23],[1,$w,1,24],[1,$w,1,25]] as [$a,$t,$o,$d])$deny("binding $a/$t/$o/$d",fn()=>$apply($v,bin2hex(random_bytes(16)),actor:$a,tenant:$t,offer:$o,doc:$d));
foreach(['customer_document_approvals','customer_document_events','audit_logs'] as $table){
 $reset();$v=$version();$request=bin2hex(random_bytes(16));$pdo->exec("CREATE TRIGGER fail_review BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");
 $deny('atomic '.$table,fn()=>$apply($v,$request),PDOException::class);$pdo->exec('DROP TRIGGER fail_review');$apply($v,$request);$check(true,'retry after rolled back '.$table);
}
// The read page signs the database version, including this action, in its shared snapshot.
$reset();$data=(new TenantOfferCustomerDocumentPage($pdo))->data(1,$w,1,21,'review-workspace',str_repeat('s',32));
$form=TenantOfferCustomerDocumentForm::request(1,$w,1,21,'review-workspace',str_repeat('s',32),$data['documentActionForms']['request_review']+['id'=>'21','document_action'=>'request_review']);$apply($form['expected'],$form['request']);$check(true,'page signature and review request integrate');
$writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$writer->exec('SET SESSION innodb_lock_wait_timeout=1');
foreach([["UPDATE users SET status='locked' WHERE id=2","UPDATE users SET status='active' WHERE id=2",[2],'reviewer account'],["DELETE FROM tenant_offer_assignments WHERE user_id=2 AND tenant_id=$w AND offer_id=1","INSERT INTO tenant_offer_assignments VALUES($w,1,2)",[2],'reviewer assignment'],['DELETE FROM user_roles WHERE user_id=3','INSERT INTO user_roles VALUES(3,90)',[3],'global reviewer role']] as [$change,$restore,$ids,$label]){
 $reset();$v=$version();$blocked=false;
 $pdo->beforePrepare=static function(string $sql)use($pdo,$writer,$change,&$blocked):void{if(!str_starts_with($sql,'DELETE FROM customer_document_approvals'))return;$pdo->beforePrepare=null;try{$writer->exec($change);}catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}};
 $apply($v,bin2hex(random_bytes(16)),$ids);$check($blocked,'concurrent '.$label.' waits until commit');
 $writer->exec($change);$reset();$v=$version();$deny('next request sees '.$label.' revocation',fn()=>$apply($v,bin2hex(random_bytes(16)),$ids));$writer->exec($restore);
}
$reset();$v=$version();$pdo->beforePrepare=static function(string $sql)use($pdo,$writer):void{if(!str_starts_with($sql,'SELECT d.* FROM customer_documents d'))return;$pdo->beforePrepare=null;$writer->exec("UPDATE customer_documents SET title='Concurrent edit' WHERE id=21");};$caught=false;try{$apply($v,bin2hex(random_bytes(16)));}catch(PermissionConflict){$caught=true;}$check($caught&&!$pdo->inTransaction()&&$pdo->query('SELECT status FROM customer_documents WHERE id=21')->fetchColumn()==='draft','parallel document update blocks request without losing competing edit');
// The deliberate competing edit survives; the deny helper's whole-database equality does not apply here.

$reset();$v=$version();foreach([['TENANT_OFFER_READS','0'],['TENANT_WORKSPACE_UI','0'],['APP_ENV','production']] as [$key,$value]){$old=$_ENV[$key];$_ENV[$key]=$value;$deny('disabled '.$key,fn()=>$apply($v,bin2hex(random_bytes(16))));$_ENV[$key]=$old;}
$pdo->beginTransaction();$caught=false;try{$apply($v,bin2hex(random_bytes(16)));}catch(LogicException){$caught=true;}$check($caught&&$pdo->inTransaction(),'caller transaction retained');$pdo->rollBack();
$pdo->exec('ALTER TABLE customer_documents DROP COLUMN approval_mode');$clearMetadata();$deny('missing review schema state',fn()=>$version());$v=$service->state(3,$w,1,21,'revoke')['expected'];$deny('missing review schema write',fn()=>$apply($v,bin2hex(random_bytes(16)),actor:3));
$check(!$pdo->inTransaction(),'final cleanup');
echo json_encode(['count'=>count($checks),'passed'=>$checks,'literal_deployed_database_parity'=>true,'current_reviewer_offer_access'=>true,'two_connection_checks'=>true,'notifications_sent'=>false,'notification_transport_connected'=>false,'http_connected'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
