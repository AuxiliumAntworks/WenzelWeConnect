<?php
$pdo->exec('ALTER TABLE tender_price_request_documents ADD request_id BIGINT UNSIGNED NOT NULL DEFAULT 0');
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-requests.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-request-changes.sql')) as $sql)$pdo->exec($sql);
$pdo->exec('CREATE TABLE tender_mail_log(request_id BIGINT UNSIGNED)');
$requests=new App\Tenancy\TenantTenderRequests($pdo,$root);
$rt=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);$re=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$rt));
$rd=$docs->store(1,$w,$rt,$re,bin2hex(random_bytes(16)),'request.txt','original','Request document');$rk=bin2hex(random_bytes(16));
repairAssert(array_map('intval',array_column($requests->people(1,$w,$rt),'id'))===[1],'Recipient candidates expanded');
$r=$requests->create(1,$w,$rt,$re,$rk,1,'Price request','Draft details','2026-12-01T12:30',[$rd]);
repairAssert($requests->create(1,$w,$rt,$re,$rk,1,'Price request','Draft details','2026-12-01T12:30',[$rd])===$r,'Draft replay duplicated');
$list=$requests->listing(1,$w,$rt);repairAssert(count($list)===1&&$list[0]['status_code']==='draft'&&!str_contains(json_encode($list),'tenant-draft-'),'Draft list leaked token or wrong status');
$blocked(fn()=>$requests->create(1,$w,$rt,$re,$rk,1,'Changed','Draft details','2026-12-01T12:30',[$rd]),'Changed replay accepted');
$blocked(fn()=>$requests->create(1,$w,$rt,$re,bin2hex(random_bytes(16)),3,'Bad recipient','','2026-12-01T12:30',[]),'Foreign recipient allowed');
$blocked(fn()=>$requests->create(1,$w,$rt,$re,bin2hex(random_bytes(16)),1,'Bad document','','2026-12-01T12:30',[$second]),'Wrong tender document allowed');
$blocked(fn()=>$requests->create(1,$w,$rt,$re,bin2hex(random_bytes(16)),1,'Bad date','','2026-02-30T12:30',[]),'Invalid deadline allowed');
$blocked(fn()=>$requests->create(1,$w,$rt,str_repeat('0',64),bin2hex(random_bytes(16)),1,'Stale','','2026-12-01T12:30',[]),'Stale form allowed');
$blocked(fn()=>$docs->removalVersion(1,$w,$rt,$rd),'Draft document could be removed');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',0)");
$blocked(fn()=>$requests->create(1,$w,$rt,$re,bin2hex(random_bytes(16)),1,'No docs right','','2026-12-01T12:30',[$rd]),'Document rights bypass');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE scope_code='tenders.documents'");
$pdo->exec("CREATE TRIGGER reject_request_write BEFORE INSERT ON tenant_tender_request_writes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic receipt failure'");
try{$requests->create(1,$w,$rt,$re,bin2hex(random_bytes(16)),1,'Rollback','','2026-12-01T12:30',[$rd]);throw new RuntimeException('Receipt failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_request_write');repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tender_price_requests')->fetchColumn()===1,'Draft failure left record');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$requests->create(1,$w,$rt,$re,$rk,1,'Price request','Draft details','2026-12-01T12:30',[$rd]),'Write revocation bypassed by replay');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE scope_code='tenders'");
$edit=$requests->editable(1,$w,$rt,$r);$ek=bin2hex(random_bytes(16));
$requests->create(1,$w,$rt,$edit['expected'],$ek,1,'Changed draft','New description','2026-12-02T14:00',[$rd],$r);
repairAssert($requests->create(1,$w,$rt,$edit['expected'],$ek,1,'Changed draft','New description','2026-12-02T14:00',[$rd],$r)===$r,'Edit replay failed');
$blocked(fn()=>$requests->create(1,$w,$rt,$edit['expected'],bin2hex(random_bytes(16)),1,'Stale draft','','2026-12-02T14:00',[],$r),'Stale edit accepted');
$fresh=$requests->editable(1,$w,$rt,$r);
foreach(['tender_mail_log','tender_price_request_messages'] as $table){$pdo->exec('INSERT INTO '.$table.'(request_id) VALUES('.$r.')');$blocked(fn()=>$requests->cancel(1,$w,$rt,$r,$fresh['expected'],bin2hex(random_bytes(16))),'Active request cancelled');$pdo->exec('DELETE FROM '.$table);}
$pdo->exec("CREATE TRIGGER reject_request_change BEFORE INSERT ON tenant_tender_request_changes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic change failure'");
try{$requests->create(1,$w,$rt,$fresh['expected'],bin2hex(random_bytes(16)),1,'Rollback edit','','2026-12-02T14:00',[],$r);throw new RuntimeException('Edit audit failure ignored');}catch(PDOException){}
try{$requests->cancel(1,$w,$rt,$r,$fresh['expected'],bin2hex(random_bytes(16)));throw new RuntimeException('Cancel audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_request_change');repairAssert($requests->editable(1,$w,$rt,$r)['expected']===$fresh['expected'],'Audit failure changed draft or references');
$blocked(fn()=>$requests->cancel(1,$w,$rt,$r,$edit['expected'],bin2hex(random_bytes(16))),'Stale cancellation accepted');
$ck=bin2hex(random_bytes(16));$requests->cancel(1,$w,$rt,$r,$fresh['expected'],$ck);$requests->cancel(1,$w,$rt,$r,$fresh['expected'],$ck);
repairAssert($requests->listing(1,$w,$rt)[0]['status_code']==='cancelled','Cancellation missing');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tender_price_request_documents WHERE request_id='.$r)->fetchColumn()===1,'Cancellation destroyed references');
$blocked(fn()=>$requests->editable(1,$w,$rt,$r),'Cancelled draft editable');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',2)");
$blocked(fn()=>$requests->cancel(1,$w,$rt,$r,$fresh['expected'],$ck),'Cancel replay bypassed revocation');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE scope_code='tenders'");
require __DIR__.'/tenant_tender_reply_cases.php';
echo "Tender draft changes: edit/cancel, replay, stale forms, mail/response protection and atomic audit rollback passed.\n";
echo "Tender price-request drafts: scoped recipients/documents, replay, conflict, deadline, reference protection and audit rollback passed.\n";
