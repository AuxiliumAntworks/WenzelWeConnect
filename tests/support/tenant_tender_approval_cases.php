<?php
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-approvals.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-submissions.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-results.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-corrections.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-archives.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-deliveries.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-public-links.sql')) as $sql)$pdo->exec($sql);
$approval=new App\Tenancy\TenantTenderApproval($pdo,$root);
repairAssert(!$approval->decisionAllowed(1,$w,$rt),'Approval permission automatically granted');
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.approval',3)");
repairAssert(count($approval->people(1,$w,$rt))===2,'Wrong approver candidates');
require __DIR__.'/tenant_tender_approval_sysadmin_cases.php';
foreach([['any','approved',null,'approved'],['all','approved','approved','approved'],['any','rejected','approved','approved'],['any','rejected','rejected','rejected'],['all','rejected',null,'rejected']] as [$mode,$first,$second,$outcome]){
 $at=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
 $av=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$at));
 $ad=$docs->store(1,$w,$at,$av,bin2hex(random_bytes(16)),'approval.txt','final','Approval content');
 $expected=$approval->version(1,$w,$at);$key=bin2hex(random_bytes(16));
 $blocked(fn()=>$approval->request(1,$g,$at,$expected,$key,$mode,[1,2]),'Cross-tenant approval accepted');
 $blocked(fn()=>$approval->request(1,$w,$at,$expected,$key,$mode,[3]),'Unqualified approver accepted');
 $pdo->exec("CREATE TRIGGER reject_approval_round BEFORE INSERT ON tenant_tender_approval_decisions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic round failure'");
 try{$approval->request(1,$w,$at,$expected,$key,$mode,[1,2]);throw new RuntimeException('Round write failure ignored');}catch(PDOException){}
 $pdo->exec('DROP TRIGGER reject_approval_round');repairAssert($approval->current(1,$w,$at)===null&&$service->find(1,$w,$at)['status_code']!=='approval','Failed round left partial state');
 $roundId=$approval->request(1,$w,$at,$expected,$key,$mode,[1,2]);
 repairAssert($approval->request(1,$w,$at,$expected,$key,$mode,[1,2])===$roundId,'Request replay duplicated approval');
 $blocked(fn()=>$approval->request(1,$w,$at,$expected,$key,$mode,[1]),'Changed approval replay accepted');
 $blocked(fn()=>$service->save(1,$w,$at,1,App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$at)),bin2hex(random_bytes(16)),$data),'Approval parent editable');
 $blocked(fn()=>$docs->store(1,$w,$at,$av,bin2hex(random_bytes(16)),'late.txt','final','Changed stand'),'Approval documents editable');
 $expected=$approval->version(1,$w,$at);$decisionKey=bin2hex(random_bytes(16));
 $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.approval',0)");
 $blocked(fn()=>$approval->decide(1,$w,$at,$roundId,$expected,$decisionKey,$first,'Test decision'),'Revoked approver could decide');
 $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.approval'");
 $ap=$root.'/storage/tender_documents/'.$pdo->query('SELECT storage_path FROM tender_documents WHERE id='.$ad)->fetchColumn();chmod($ap,0600);file_put_contents($ap,'Altered content!');
 $blocked(fn()=>$approval->decide(1,$w,$at,$roundId,$expected,$decisionKey,$first,'Test decision'),'Changed final file approved');file_put_contents($ap,'Approval content');chmod($ap,0440);
 $pdo->exec("CREATE TRIGGER reject_approval_decision BEFORE UPDATE ON tenant_tender_approval_decisions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic decision failure'");
 try{$approval->decide(1,$w,$at,$roundId,$expected,$decisionKey,$first,'Test decision');throw new RuntimeException('Decision write failure ignored');}catch(PDOException){}
 $pdo->exec('DROP TRIGGER reject_approval_decision');repairAssert($approval->current(1,$w,$at)['decisions'][0]['status']==='pending','Failed decision partially stored');
 $result=$approval->decide(1,$w,$at,$roundId,$expected,$decisionKey,$first,'Test decision');
 repairAssert($result===($second?'pending':$outcome),'First decision wrong aggregation');
 repairAssert($approval->decide(1,$w,$at,$roundId,$expected,$decisionKey,$first,'Test decision')===$result,'Decision replay failed');
 if($second){
  $blocked(fn()=>$approval->decide(2,$w,$at,$roundId,$expected,bin2hex(random_bytes(16)),$second,'Test decision'),'Stale decision allowed');
  repairAssert($approval->decide(2,$w,$at,$roundId,$approval->version(2,$w,$at),bin2hex(random_bytes(16)),$second,'Test decision')===$outcome,'Final decision wrong aggregation');
 }
 repairAssert($approval->current(1,$w,$at)['mode']===$mode,'Persisted rule changed');
 repairAssert(($service->find(1,$w,$at)['status_code']==='approval')===($outcome==='approved'),'Parent lock not consistent');
 if($outcome==='rejected'){
  $next=$approval->request(1,$w,$at,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'any',[1]);
  repairAssert($next!==$roundId&&$approval->current(1,$w,$at)['mode']==='any','New round did not permit per-object rule');
  repairAssert($approval->decide(1,$w,$at,$next,$approval->version(1,$w,$at),bin2hex(random_bytes(16)),'approved','')==='approved','Single approver failed');
 }
}
echo "Tender approvals: per-round any/all, candidates, tenant boundaries, revocation, integrity, replay, atomic rollback, stale decisions, rejection/restart and parent locking passed.\n";

require __DIR__.'/tenant_tender_approval_package_cases.php';
require __DIR__.'/tenant_tender_submission_cases.php';
require __DIR__.'/tenant_tender_result_cases.php';
require __DIR__.'/tenant_tender_correction_cases.php';
require __DIR__.'/tenant_tender_archive_cases.php';
require __DIR__.'/tenant_tender_delivery_cases.php';
require __DIR__.'/tenant_tender_approval_notification_cases.php';
require __DIR__.'/tenant_tender_public_link_cases.php';
require __DIR__.'/tenant_tender_approval_history_cases.php';

require __DIR__.'/tenant_tender_approval_inbox_cases.php';

require __DIR__.'/tenant_tender_reopen_cases.php';

require __DIR__."/tenant_tender_customer_round_cases.php";
