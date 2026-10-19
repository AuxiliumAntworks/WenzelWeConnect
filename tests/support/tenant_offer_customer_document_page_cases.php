<?php
declare(strict_types=1);
use App\Tenancy\{TenantOfferCustomerDocumentPage,TenantOfferCustomerDocumentActions,TenantOfferCustomerDocumentActionCatalog,TenantOfferCustomerDocumentPeople,TenantOfferCustomerDocumentForm,PermissionConflict};
$_ENV['TENANT_WORKSPACE_UI']='1';
$service=new TenantOfferCustomerDocumentActions($pdo);$page=new TenantOfferCustomerDocumentPage($pdo);
$secret=str_repeat('s',32);$checks=[];
$check=static function(bool $ok,string $label)use(&$checks):void{repairAssert($ok,$label);$checks[]=$label;};
$get=static function(int $actor=1,int $tenant=0,int $offer=1,int $doc=21)use($page,$pdo,$w,$secret):array{
    $pdo->record=true;$pdo->statements=[];
    try{return $page->data($actor,$tenant?:$w,$offer,$doc,'workspace-test',$secret);}
    finally{$pdo->record=false;foreach($pdo->statements as $sql)repairAssert((bool)preg_match('/\A\s*(SELECT|SHOW|SET TRANSACTION)\b/i',$sql),'Page issued mutation: '.$sql);}
};
$bound=static fn(array $data,string $action,int $actor=1):array=>TenantOfferCustomerDocumentForm::request($actor,$w,1,21,'workspace-test',$secret,$data['documentActionForms'][$action]+['id'=>'21','document_action'=>$action]);
$deny=static function(string $label,callable $call,string $type=DomainException::class)use($pdo,$state,$check):void{
    $before=$state();$error=null;try{$call();}catch(Throwable $e){$error=$e;}
    $check($error instanceof $type,$label.' denied');$check(!$pdo->inTransaction()&&$before===$state(),$label.' no partial mutation');
};
$grant=$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(?,1,'offers',?,1)");
foreach(array_keys(TenantOfferCustomerDocumentActionCatalog::LABELS) as $right)$grant->execute([$w,'action.offers.'.$right]);
$pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin'),(91,'superadmin','Superadmin');INSERT INTO user_roles VALUES(3,90)");
$pdo->exec("INSERT INTO customer_document_approvals(document_id,approver_user_id,status,created_at,updated_at) VALUES(21,1,'pending',NOW(),NOW())");
foreach(['draft','internal_review','approved','released','rejected','revoked'] as $status)foreach(['all','any'] as $mode){
    $pdo->prepare('UPDATE customer_documents SET status=?,approval_mode=?,public_enabled=1 WHERE id=21')->execute([$status,$mode]);
    $before=$state();$expected=$baseline(21);$actual=$get();
    $check(array_intersect_key($actual,$expected)===$expected,'existing detail parity '.$status.'/'.$mode);
    $expectedForms=match($status){'draft','rejected'=>['request_review','restore_version','send_internal'],'internal_review'=>['approve','reject','restore_version','send_internal'],'approved'=>['restore_version','release','release_and_send','send_internal'],'released'=>['restore_version','revoke','send_contact','send_internal'],default=>['restore_version','send_internal']};
    $check(array_keys($actual['documentActionForms'])===$expectedForms,'implemented forms '.$status.'/'.$mode);
    foreach($expectedForms as $action)$check($bound($actual,$action)['expected']===$service->state(1,$w,1,21,$action)['expected'],'signed displayed version '.$action.'/'.$mode);
    $check($before===$state()&&!$pdo->inTransaction(),'read only '.$status.'/'.$mode);
}
$data=$get();$check(array_map('intval',array_column($data['users'],'id'))===[3,1],'eligible users include unassigned Sysadmin only');
$check(count($data['approvals'])===2&&array_column($data['attachments'],'id')===[32,31]&&count($data['downloads'])===100,'history remains complete independently of selection');
$pdo->exec("UPDATE customer_documents SET status='internal_review' WHERE id=21");
$data=$get(actor:3);$check($data['documentIsGlobalSysadmin']&&array_keys($data['documentActionForms'])===['approve','reject','restore_version','send_internal'],'Sysadmin forms without own review assignment');
$check(count(array_filter($data['approvals'],fn($a)=>(int)$a['approver_user_id']===3))===0,'Sysadmin form invents no review assignment');
$pdo->exec("UPDATE customer_document_approvals SET status='approved' WHERE approver_user_id=1");
$check(array_keys($get()['documentActionForms'])===['restore_version','send_internal'],'normal actor without pending approval gets no decision form');
$pdo->exec("UPDATE customer_document_approvals SET status='pending' WHERE approver_user_id=1");
foreach(['approve','reject'] as $action){
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.approval.$action',0)");
    $data=$get();$check(!isset($data['documentActionForms'][$action])&&!$data['documentActionAvailability'][$action],'individual decision denial '.$action);
    $pdo->exec('DELETE FROM tenant_user_action_overrides');
}
$pdo->exec("UPDATE customer_documents SET status='approved' WHERE id=21");
foreach(['documents.release','documents.send.external'] as $right){
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$right',0)");
    $data=$get();$check(!$data['documentActionAvailability']['release_and_send'],'combined action requires '.$right);
    $check(isset($data['documentActionForms']['release'])===($right!=='documents.release'),'release independently follows own right '.$right);
    $pdo->exec('DELETE FROM tenant_user_action_overrides');
}
foreach(['view','documents.view'] as $right){$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$right',0)");$deny('base permission '.$right,fn()=>$get());$pdo->exec('DELETE FROM tenant_user_action_overrides');}
foreach([[1,$g,1,21],[1,$w,3,21],[1,$w,1,23],[1,$w,1,24],[1,$w,1,25],[1,$w,1,99999],[0,$w,1,21]] as [$a,$t,$o,$d])$deny("scope $a/$t/$o/$d",fn()=>$get($a,$t,$o,$d));
foreach([["UPDATE users SET status='locked' WHERE id=3","UPDATE users SET status='active' WHERE id=3",'locked Sysadmin'],['DELETE FROM user_roles WHERE user_id=3','INSERT INTO user_roles VALUES(3,90)','revoked Sysadmin'],['UPDATE user_roles SET role_id=91 WHERE user_id=3','UPDATE user_roles SET role_id=90 WHERE user_id=3','Superadmin']] as [$change,$restore,$label]){$pdo->exec($change);$deny($label,fn()=>$get(actor:3));$pdo->exec($restore);}
foreach([['TENANT_OFFER_READS','0'],['TENANT_WORKSPACE_UI','0'],['APP_ENV','production']] as [$key,$value]){$old=$_ENV[$key];$_ENV[$key]=$value;$deny('disabled '.$key,fn()=>$get());$_ENV[$key]=$old;}
$pdo->beginTransaction();$error=null;try{$get();}catch(Throwable $e){$error=$e;}$check($error instanceof LogicException&&$pdo->inTransaction(),'caller transaction untouched');$pdo->rollBack();
foreach([fn()=>(new App\Tenancy\TenantOfferCustomerDocumentDetail($pdo))->inSnapshot(1,$w,1,21),fn()=>(new TenantOfferCustomerDocumentPeople($pdo))->inSnapshot(1,$w,1,21),fn()=>$service->stateInSnapshot(1,$w,1,21,'release')] as $i=>$call)$deny('snapshot method '.$i.' requires transaction',$call,LogicException::class);
$pdo->exec('RENAME TABLE customer_document_events TO saved_document_events');$deny('child query failure',fn()=>$get(),PDOException::class);$pdo->exec('RENAME TABLE saved_document_events TO customer_document_events');
// A second connection commits after detail was read, before people and signed form versions are captured.
$writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$interleave=static function(callable $write)use($pdo):void{$seen=0;$pdo->beforePrepare=static function(string $sql)use($pdo,$write,&$seen):void{if(!str_starts_with($sql,'SELECT * FROM customer_documents WHERE id=') || ++$seen!==2)return;$pdo->beforePrepare=null;$write();};};
$before=$get();$oldVersion=$bound($before,'release')['expected'];
$interleave(static function()use($writer):void{
    $writer->beginTransaction();
    $writer->exec("UPDATE customer_documents SET body_html='<p>Concurrent replacement</p>' WHERE id=21;UPDATE customer_documents SET original_name='Concurrent attachment' WHERE id=31;UPDATE customer_document_approvals SET comment='Concurrent review' WHERE document_id=21;INSERT INTO customer_document_events(document_id,event_type,created_at) VALUES(21,'concurrent',NOW());UPDATE users SET status='locked' WHERE id=3");
    $writer->commit();
});
$during=$get();$check($pdo->beforePrepare===null,'concurrent writer executed between detail and forms');
$check($during['document']===$before['document']&&$during['approvals']===$before['approvals']&&$during['attachments']===$before['attachments']&&$during['events']===$before['events']&&$during['users']===$before['users'],'display history and selection share snapshot');
$binding=$bound($during,'release');$check($binding['expected']===$oldVersion,'form signs displayed old snapshot, never unseen update');
$deny('old displayed version after concurrent update',fn()=>$service->apply(1,$w,1,21,'release',$binding['expected'],$binding['request']),PermissionConflict::class);
$after=$get();$check($after['document']['body_html']==='<p>Concurrent replacement</p>'&&array_column($after['users'],'id')===[1]&&$bound($after,'release')['expected']!==$oldVersion,'next page sees committed content and candidate revocation');
$writer->exec("UPDATE users SET status='active' WHERE id=3");
$interleave(static fn()=>$writer->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.release',0)"));
$during=$get();$binding=$bound($during,'release');$check($during['documentRights']['documents.release'],'same snapshot retains earlier permission');
$deny('next write sees concurrent action denial',fn()=>$service->apply(1,$w,1,21,'release',$binding['expected'],$binding['request']));
$check(!isset($get()['documentActionForms']['release']),'next page removes revoked action');$pdo->exec('DELETE FROM tenant_user_action_overrides');
$interleave(static fn()=>$writer->exec('DELETE FROM user_roles WHERE user_id=3'));
$during=$get(actor:3);$binding=$bound($during,'release',3);$check($during['documentIsGlobalSysadmin'],'Sysadmin identity and forms share snapshot');
$deny('write after concurrent Sysadmin revocation',fn()=>$service->apply(3,$w,1,21,'release',$binding['expected'],$binding['request']));$deny('page after concurrent Sysadmin revocation',fn()=>$get(actor:3));
$pdo->exec('INSERT INTO user_roles VALUES(3,90)');
// Optional schema must not disappear silently behind a valid approval signature.
$pdo->exec("UPDATE customer_documents SET status='internal_review' WHERE id=21;ALTER TABLE customer_documents DROP COLUMN approval_mode;DROP TABLE customer_document_versions;DROP TABLE customer_document_pdf_password_history");$clearMetadata();
$data=$get();$check(count($data['documentFeatureWarnings'])===3&&array_keys($data['documentActionForms'])===['send_internal']&&!$data['documentActionAvailability']['restore_version'],'missing optional schema preserves warnings and suppresses unready forms');
foreach(['approve','reject'] as $action){
    $deny('missing approval mode state '.$action,fn()=>$service->state(3,$w,1,21,$action));
    $v=$service->state(3,$w,1,21,'revoke')['expected'];
    $deny('missing approval mode write '.$action,fn()=>$service->apply(3,$w,1,21,$action,$v,bin2hex(random_bytes(16))));
}
$check(!$pdo->inTransaction(),'final transaction cleanup');
echo json_encode(['passed'=>$checks,'count'=>count($checks),'shared_snapshot'=>true,'two_connection_interleaving'=>true,'read_only_sql'=>true,'http_connected'=>false,'ui_changed'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
