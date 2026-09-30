<?php
// Included only by the guarded synthetic MariaDB test.
$pdo->exec('CREATE TABLE tender_activity_log(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tender_id BIGINT UNSIGNED,actor_user_id INT UNSIGNED,event_type VARCHAR(60),message TEXT,metadata_json LONGTEXT,created_at DATETIME)');
$batchTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$batchVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$batchTender));
$batchKey=bin2hex(random_bytes(16));
$batchFiles=[['name'=>'first.txt','bytes'=>'First document'],['name'=>'second.txt','bytes'=>'Second document']];
$batchIds=$docs->storeBatch(1,$w,$batchTender,$batchVersion,$batchKey,'original',$batchFiles,'Uploadnotiz <unverändert>');
repairAssert(count($batchIds)===2&&count($docs->listing(1,$w,$batchTender))===2,'Batch files missing');
foreach($docs->listing(1,$w,$batchTender) as $batchRow)repairAssert($batchRow['note']==='Uploadnotiz <unverändert>','Upload note lost');
repairAssert($docs->download(1,$w,$batchTender,$batchIds[1])['bytes']==='Second document','Batch download differs');
repairAssert($docs->storeBatch(1,$w,$batchTender,$batchVersion,$batchKey,'original',$batchFiles,'Uploadnotiz <unverändert>')===$batchIds,'Batch replay duplicated');
$blocked(fn()=>$docs->storeBatch(1,$w,$batchTender,$batchVersion,$batchKey,'original',[$batchFiles[0]],'Uploadnotiz <unverändert>'),'Changed file count accepted');
$blocked(fn()=>$docs->storeBatch(1,$w,$batchTender,$batchVersion,$batchKey,'original',$batchFiles,'Changed note'),'Changed note accepted');
$blocked(fn()=>$docs->storeBatch(1,$w,$gid,$batchVersion,bin2hex(random_bytes(16)),'original',$batchFiles,''),'Foreign parent accepted for batch');
$blocked(fn()=>$docs->storeBatch(1,$w,$batchTender,str_repeat('0',64),bin2hex(random_bytes(16)),'original',$batchFiles,''),'Stale batch accepted');
$batchPaths=glob($root.'/storage/tender_documents/'.$batchTender.'/*');
$blocked(fn()=>$docs->storeBatch(1,$w,$batchTender,$batchVersion,bin2hex(random_bytes(16)),'working',[$batchFiles[0],['name'=>'invalid.bin','bytes'=>"\0\1\2\3\0\1\2\3"]],''),'Invalid later file accepted');
repairAssert(count($docs->listing(1,$w,$batchTender))===2&&glob($root.'/storage/tender_documents/'.$batchTender.'/*')===$batchPaths,'Partial batch persisted');
$pdo->exec("CREATE TRIGGER reject_batch_audit BEFORE INSERT ON tender_activity_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
try{$docs->storeBatch(1,$w,$batchTender,$batchVersion,bin2hex(random_bytes(16)),'original',$batchFiles,'');throw new RuntimeException('Batch audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_batch_audit');
repairAssert(count($docs->listing(1,$w,$batchTender))===2&&glob($root.'/storage/tender_documents/'.$batchTender.'/*')===$batchPaths,'Audit failure left batch files');
$pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$w AND scope_code='tenders.documents'");
$blocked(fn()=>$docs->storeBatch(1,$w,$batchTender,$batchVersion,bin2hex(random_bytes(16)),'original',$batchFiles,''),'Document reader uploaded batch');
$pdo->exec("INSERT INTO users(id,status) VALUES(99,'active'); INSERT INTO roles(id,code,name) VALUES(99,'sysadmin','Sysadmin'); INSERT INTO user_roles(user_id,role_id) VALUES(99,99)");
repairAssert(count($docs->storeBatch(99,$w,$batchTender,$batchVersion,bin2hex(random_bytes(16)),'original',[$batchFiles[0]],'Sysadmin'))===1,'Sysadmin without membership denied');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$docs->storeBatch(99,$w,$batchTender,$batchVersion,bin2hex(random_bytes(16)),'original',$batchFiles,''),'Locked sysadmin uploaded');
$pdo->exec("UPDATE users SET status='active' WHERE id=99; DELETE FROM user_roles WHERE user_id=99");
$blocked(fn()=>$docs->storeBatch(99,$w,$batchTender,$batchVersion,bin2hex(random_bytes(16)),'original',$batchFiles,''),'Revoked sysadmin uploaded');
$pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND scope_code='tenders.documents'");
$pdo->exec("UPDATE tenders SET status_code='submitted' WHERE id=$batchTender");
$blocked(fn()=>$docs->storeBatch(1,$w,$batchTender,$batchVersion,bin2hex(random_bytes(16)),'original',$batchFiles,''),'Locked workflow accepted batch');
echo "Tender batch upload: multiple files and notes, replay, changed input, tenant/rights/status, sysadmin revocation and atomic file/audit rollback passed.\n";
