<?php
declare(strict_types=1);
use App\Tenancy\{TenantOfferCustomerDocumentActions,PermissionConflict};
require __DIR__.'/CustomerDocumentPublicationReference.php';
$_ENV['TENANT_WORKSPACE_UI']='1';
$pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(80),entity_id VARCHAR(100),ip_address VARCHAR(64),user_agent VARCHAR(1000),new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.release',1),($w,1,'offers','action.offers.documents.revoke',1)");
$service=new TenantOfferCustomerDocumentActions($pdo);$checks=[];
$check=static function(bool $ok,string $label)use(&$checks):void{repairAssert($ok,$label);$checks[]=$label;};
$version=static fn(string $action='release',int $actor=1,int $doc=21):string=>$service->state($actor,$w,1,$doc,$action)['expected'];
$apply=static fn(string $action,string $expected,string $request,int $actor=1,int $tenant=0,int $offer=1,int $doc=21):array=>$service->apply($actor,$tenant?:$w,$offer,$doc,$action,$expected,$request,'192.0.2.1','Synthetic publication test');
$deny=static function(string $label,callable $call,string $exception=DomainException::class)use($pdo,$state,$check):void{
    $before=$state();$caught=null;try{$call();}catch(Throwable $e){$caught=$e;}
    $check($caught instanceof $exception,$label.' exception');
    $check(!$pdo->inTransaction()&&$before===$state(),$label.' no partial changes');
};
$reset=static function(string $status='approved',int $doc=21)use($pdo):void{
    $pdo->prepare('UPDATE customer_documents SET status=?,public_enabled=0,public_token=?,released_at=NULL,released_by=NULL,updated_at="2026-10-16 08:00:00" WHERE id=?')->execute([$status,hash('sha256','synthetic-document-'.$doc),$doc]);
};
$row=static fn(int $id=21):array=>$pdo->query('SELECT * FROM customer_documents WHERE id='.$id)->fetch();
// Compare actual database effects to the fresh deployed branch, not a rewritten expectation.
foreach(['letter'=>21,'upload'=>22] as $type=>$id)foreach(['release','revoke'] as $action){
    foreach($action==='release'?['approved']:['draft','internal_review','approved','released','rejected','revoked'] as $status){
        $reset($status,$id);$old=$row($id);$pdo->beginTransaction();customerDocumentPublicationReference($pdo,$old,1,$action);$expected=$row($id);$pdo->rollBack();
        $v=$version($action,doc:$id);$request=bin2hex(random_bytes(16));$result=$apply($action,$v,$request,doc:$id);$actual=$row($id);
        foreach(['updated_at','released_at'] as $time)unset($expected[$time],$actual[$time]);
        $check($actual===$expected&&$result['already_applied']===false,$type.' '.$action.' '.$status.' deployed business parity');
    }
}
$before=$state();$pdo->record=true;$pdo->statements=[];$version();$pdo->record=false;
$check($before===$state()&&!$pdo->inTransaction(),'form state is read only');
$check(count(array_filter($pdo->statements,static fn($sql)=>!preg_match('/^\s*(SELECT|SHOW|SET TRANSACTION)\b/i',$sql)))===0,'no schema/backfill SQL in form state');
foreach(['draft','internal_review','released','rejected','revoked'] as $status){$reset($status);$v=$version();$deny('release status '.$status,fn()=>$apply('release',$v,bin2hex(random_bytes(16))));}
$reset();$pdo->exec('UPDATE customer_documents SET public_token=NULL WHERE id=21');$v=$version();$request=bin2hex(random_bytes(16));$apply('release',$v,$request);$token=$row()['public_token'];
$check((bool)preg_match('/^[a-f0-9]{64}$/D',$token),'new cryptographic public token');
$before=$state();$result=$apply('release',$v,$request);$check($result===['already_applied'=>true,'status'=>'released']&&$before===$state(),'same request is durable no-op');
$newService=new TenantOfferCustomerDocumentActions($pdo);$before=$state();$newService->apply(1,$w,1,21,'release',$v,$request);$check($before===$state(),'retry survives service recreation');
$rv=$version('revoke');$apply('revoke',$rv,bin2hex(random_bytes(16)));$before=$state();$result=$apply('release',$v,$request);
$check($before===$state()&&$result['status']==='revoked'&&!$row()['public_enabled']&&$row()['public_token']===$token,'retry does not reopen revoked link or rotate token');
$deny('request reused for another action',fn()=>$apply('revoke',$version('revoke'),$request),PermissionConflict::class);
$deny('request reused with another version',fn()=>$apply('release',str_repeat('f',64),$request),PermissionConflict::class);
$reset();$v=$version();$apply('release',$v,bin2hex(random_bytes(16)));$deny('stale different request',fn()=>$apply('release',$v,bin2hex(random_bytes(16))),PermissionConflict::class);
foreach([
 ['document body',"UPDATE customer_documents SET body_html=CONCAT(body_html,' changed') WHERE id=21"],
 ['attachment metadata',"UPDATE customer_documents SET original_name=CONCAT(original_name,' changed') WHERE id=31"],
 ['attachment order','UPDATE customer_document_attachments SET sort_order=sort_order+1 WHERE document_id=21'],
 ['approval comment',"UPDATE customer_document_approvals SET comment=CONCAT(comment,' changed') WHERE document_id=21"],
 ['document event',"INSERT INTO customer_document_events(document_id,event_type,created_at) VALUES(21,'synthetic',NOW())"]
] as [$label,$sql]){$reset();$v=$version();$pdo->exec($sql);$deny('stale '.$label,fn()=>$apply('release',$v,bin2hex(random_bytes(16))),PermissionConflict::class);}
foreach(['view','documents.view','documents.release','documents.revoke'] as $right){
 $reset();$action=$right==='documents.revoke'?'revoke':'release';$v=$version($action);
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$right',0)");
 $deny('live revoked '.$right,fn()=>$apply($action,$v,bin2hex(random_bytes(16))));$pdo->exec('DELETE FROM tenant_user_action_overrides');
}
foreach([
 ['account',"UPDATE users SET status='locked' WHERE id=1","UPDATE users SET status='active' WHERE id=1"],
 ['membership',"UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"],
 ['workspace',"UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w","UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w"],
 ['hidden offer','UPDATE offers SET hidden_at=NOW() WHERE id=1','UPDATE offers SET hidden_at=NULL WHERE id=1'],
 ['data level',"INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'offers',2)",'DELETE FROM tenant_user_permission_overrides']
] as [$label,$change,$restore]){$reset();$v=$version();$pdo->exec($change);$deny('live '.$label,fn()=>$apply('release',$v,bin2hex(random_bytes(16))));$pdo->exec($restore);}
$reset();$v=$version();foreach([[1,$g,1,21],[1,$w,3,21],[1,$w,1,23],[1,$w,1,24],[1,$w,1,25],[1,$w,1,9999]] as [$a,$t,$o,$d])$deny("ownership $a/$t/$o/$d",fn()=>$apply('release',$v,bin2hex(random_bytes(16)),$a,$t,$o,$d));
$pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin'),(91,'superadmin','Superadmin');INSERT INTO user_roles VALUES(3,90)");
$reset();$v=$version(actor:3);$request=bin2hex(random_bytes(16));$apply('release',$v,$request,actor:3);$check((int)$row()['released_by']===3,'Sysadmin without membership/grant writes actual actor');
$deny('replay by different actor',fn()=>$apply('release',$v,$request),PermissionConflict::class);
foreach([["UPDATE users SET status='locked' WHERE id=3","UPDATE users SET status='active' WHERE id=3",'locked Sysadmin'],['DELETE FROM user_roles WHERE user_id=3','INSERT INTO user_roles VALUES(3,90)','revoked Sysadmin'],['UPDATE user_roles SET role_id=91 WHERE user_id=3','UPDATE user_roles SET role_id=90 WHERE user_id=3','Superadmin']] as [$change,$restore,$label]){
 $pdo->exec($change);$deny($label.' retry',fn()=>$apply('release',$v,$request,actor:3));$pdo->exec($restore);
}
// Deny publication of broken/cross-tenant attachments, but always allow a permitted revocation.
foreach([["UPDATE customer_documents SET tenant_id=$g WHERE id=31","UPDATE customer_documents SET tenant_id=$w WHERE id=31",'foreign'],["UPDATE customer_documents SET document_type='letter' WHERE id=31","UPDATE customer_documents SET document_type='upload' WHERE id=31",'wrong type']] as [$change,$restore,$label]){
 $reset();$pdo->exec($change);$v=$version();$deny('attachment '.$label,fn()=>$apply('release',$v,bin2hex(random_bytes(16))));
 $apply('revoke',$version('revoke'),bin2hex(random_bytes(16)));$check($row()['status']==='revoked','broken attachment remains revocable '.$label);$pdo->exec($restore);
}
$reset();$v=$version();foreach(['release_and_send','send_contact','send_internal','request_review','restore_version','bogus'] as $bad)$deny('unsupported '.$bad,fn()=>$apply($bad,$v,bin2hex(random_bytes(16))),InvalidArgumentException::class);
foreach([['bad',bin2hex(random_bytes(16))],[$v,'bad']] as [$badVersion,$badRequest])$deny('malformed binding',fn()=>$apply('release',$badVersion,$badRequest),InvalidArgumentException::class);
foreach(['customer_document_events','audit_logs'] as $table){
 $reset();$v=$version();$request=bin2hex(random_bytes(16));$pdo->exec("CREATE TRIGGER reject_publication BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");
 $deny('atomic '.$table.' failure',fn()=>$apply('release',$v,$request),PDOException::class);$pdo->exec('DROP TRIGGER reject_publication');
 $apply('release',$v,$request);$check($row()['status']==='released','failed transaction remains retryable '.$table);
}
$reset();$v=$version();foreach([['TENANT_OFFER_READS','0'],['TENANT_WORKSPACE_UI','0'],['APP_ENV','production']] as [$key,$value]){
 $old=$_ENV[$key];$_ENV[$key]=$value;$deny('disabled '.$key,fn()=>$apply('release',$v,bin2hex(random_bytes(16))));$_ENV[$key]=$old;
}
$pdo->beginTransaction();$caught=false;try{$apply('release',$v,bin2hex(random_bytes(16)));}catch(LogicException){$caught=true;}$check($caught&&$pdo->inTransaction(),'caller transaction preserved');$pdo->rollBack();
$writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$writer->exec('SET SESSION innodb_lock_wait_timeout=1');
$reset();$v=$version();$blocked=false;
$pdo->beforePrepare=static function(string $sql)use($pdo,$writer,$w,&$blocked):void{
 if(!str_starts_with($sql,'UPDATE customer_documents SET status="released"'))return;$pdo->beforePrepare=null;
 try{$writer->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");}catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}
};
$apply('release',$v,bin2hex(random_bytes(16)));$check($blocked,'concurrent permission revocation waits for publication transaction');
$writer->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$deny('next request sees committed revocation',fn()=>$apply('revoke',$v,bin2hex(random_bytes(16))));$writer->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
$reset();$v=$version();$pdo->beforePrepare=static function(string $sql)use($pdo,$writer):void{
 if(!str_starts_with($sql,'SELECT d.* FROM customer_documents d'))return;$pdo->beforePrepare=null;
 $writer->exec("UPDATE customer_documents SET body_html='Concurrent replacement' WHERE id=21");
};
$caught=false;try{$apply('release',$v,bin2hex(random_bytes(16)));}catch(PermissionConflict){$caught=true;}
$check($caught&&!$row()['public_enabled']&&$row()['body_html']==='Concurrent replacement','concurrent document edit wins without publication');
$audit=$pdo->query('SELECT new_data FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);$events=$pdo->query('SELECT metadata_json FROM customer_document_events WHERE metadata_json IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
$check(!str_contains(implode('',$audit).implode('',$events),$token),'public token absent from new audit metadata');
$check((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===count($events),'one atomic audit per publication event');
$reset();$v=$version();$form=App\Tenancy\TenantOfferCustomerDocumentForm::sign(1,$w,1,21,'release','workspace-test',$v,str_repeat('s',32));
$bound=App\Tenancy\TenantOfferCustomerDocumentForm::request(1,$w,1,21,'workspace-test',str_repeat('s',32),$form+['id'=>'21','document_action'=>'release']);
$result=$apply($bound['action'],$bound['expected'],$bound['request']);
$check($result['status']==='released'&&!$result['already_applied'],'signed form and live publication version integrate');
// Even a same-request second connection cannot pass the document lock concurrently.
$reset();$v=$version();$request=bin2hex(random_bytes(16));$blocked=false;
$pdo->beforePrepare=static function(string $sql)use($pdo,$writer,$w,$v,$request,&$blocked):void{
 if(!str_starts_with($sql,'UPDATE customer_documents SET status="released"'))return;$pdo->beforePrepare=null;
 try{(new TenantOfferCustomerDocumentActions($writer))->apply(1,$w,1,21,'release',$v,$request);}
 catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}
};
$apply('release',$v,$request);$before=$state();$result=(new TenantOfferCustomerDocumentActions($writer))->apply(1,$w,1,21,'release',$v,$request);
$check($blocked&&$result['already_applied']&&!$writer->inTransaction()&&$before===$state(),'simultaneous duplicate serialized then replayed without mutation');
$reset();$v=$version();$pdo->exec("DELETE FROM tenant_offer_creators WHERE tenant_id=$w AND offer_id=1");
$deny('object assignment revoked',fn()=>$apply('release',$v,bin2hex(random_bytes(16))));$pdo->exec("INSERT INTO tenant_offer_creators VALUES($w,1,1)");
$pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(3,$w,'disabled');INSERT INTO tenant_user_action_overrides VALUES(3,$w,'offers','action.offers.documents.release',0)");
$reset();$apply('release',$version(actor:3),bin2hex(random_bytes(16)),actor:3);$check($row()['status']==='released','Sysadmin ignores personal denial');$pdo->exec('DELETE FROM tenant_user_action_overrides');
$pdo->exec("INSERT INTO customer_document_events(document_id,event_type,metadata_json,created_at) VALUES(21,'legacy','broken old JSON',NOW())");
$apply('revoke',$version('revoke'),bin2hex(random_bytes(16)));$check($row()['status']==='revoked','legacy invalid event metadata does not prevent revocation');
require __DIR__.'/tenant_offer_customer_document_decision_cases.php';
echo json_encode(['passed'=>$checks,'count'=>count($checks),'deployed_release_revoke_parity'=>true,'deployed_decision_parity'=>true,'confirmed_sysadmin_override'=>true,'two_connection_checks'=>true,'http_connected'=>false,'mail_sent'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
