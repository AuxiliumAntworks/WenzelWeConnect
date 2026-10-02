<?php
// Included only in the guarded synthetic MariaDB suite; no production credentials.
$hashTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$hashVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$hashTender));
$hashStore=fn(string $name,string $group,string $bytes):int=>$docs->store(1,$w,$hashTender,$hashVersion,bin2hex(random_bytes(16)),$name,$group,$bytes);
$hashOriginal=$hashStore('original.txt','original','Synthetic original bytes');
$expectDuplicate=static function(callable $action):void{
 try{$action();}catch(InvalidArgumentException $e){repairAssert($e->getMessage()===App\Services\TenderDocumentContentGuard::DUPLICATE,'Wrong duplicate error');return;}
 throw new RuntimeException('Identical cross-group content accepted');
};
$expectDuplicate(fn()=>$hashStore('renamed-result.txt','final','Synthetic original bytes'));
$hashFinal=$hashStore('original.txt','final','Synthetic modified bytes');
$expectDuplicate(fn()=>$hashStore('renamed-original.txt','original','Synthetic modified bytes'));
$hashStore('working.txt','working','Synthetic original bytes');
$sameGroupDoc=$hashStore('second-original.txt','original','Synthetic original bytes');
// Old documents have no receipt/hash: compare actual stored bytes as well.
$pdo->exec('DELETE FROM tenant_tender_document_writes WHERE document_id IN ('.$hashOriginal.','.$sameGroupDoc.')');
$expectDuplicate(fn()=>$hashStore('legacy-copy.txt','final','Synthetic original bytes'));
$hashPaths=glob($root.'/storage/tender_documents/'.$hashTender.'/*');
$hashRows=count($docs->listing(1,$w,$hashTender));$hashAudit=(int)$pdo->query('SELECT COUNT(*) FROM tender_activity_log')->fetchColumn();
$hashReceipts=(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_document_writes')->fetchColumn();
$hashBatchKey=bin2hex(random_bytes(16));
$expectDuplicate(fn()=>$docs->storeBatch(1,$w,$hashTender,$hashVersion,$hashBatchKey,'final',[
 ['name'=>'valid.txt','bytes'=>'Unique result first in batch'],['name'=>'copy.txt','bytes'=>'Synthetic original bytes']
],''));
repairAssert(count($docs->listing(1,$w,$hashTender))===$hashRows&&glob($root.'/storage/tender_documents/'.$hashTender.'/*')===$hashPaths,'Rejected batch left files or rows');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tender_activity_log')->fetchColumn()===$hashAudit&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_document_writes')->fetchColumn()===$hashReceipts&&!$pdo->inTransaction(),'Rejected batch left receipts, audit or transaction');
$hashBatch=[['name'=>'valid.txt','bytes'=>'Unique result first in batch'],['name'=>'changed.txt','bytes'=>'Different result after rejection']];
$hashIds=$docs->storeBatch(1,$w,$hashTender,$hashVersion,$hashBatchKey,'final',$hashBatch,'');
repairAssert($docs->storeBatch(1,$w,$hashTender,$hashVersion,$hashBatchKey,'final',$hashBatch,'')===$hashIds,'Valid batch replay broken');
// Same byte count with one changed byte is a legitimate distinct result.
$hashStore('same-size.txt','final','Synthetic original byteS');
// Unavailable comparison files fail closed; no fallback to name/size.
$hashPath=$root.'/storage/tender_documents/'.$pdo->query('SELECT storage_path FROM tender_documents WHERE id='.$hashOriginal)->fetchColumn();
rename($hashPath,$hashPath.'.hold');
try{
 try{$hashStore('missing-file.txt','final','New result');throw new RuntimeException('Missing comparison file ignored');}
 catch(InvalidArgumentException $error){repairAssert(str_contains($error->getMessage(),'nicht verfügbar'),'Wrong missing file error');}
}finally{rename($hashPath.'.hold',$hashPath);}
// A locking read must see a result committed after a legacy repeatable-read snapshot.
$hashOtherPdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$hashOtherPdo->beginTransaction();$hashOtherPdo->query('SELECT COUNT(*) FROM tender_documents')->fetchColumn();
$hashStore('concurrent.txt','final','Committed after earlier snapshot');
try{$expectDuplicate(fn()=>App\Services\TenderDocumentContentGuard::assertDistinct($hashOtherPdo,$root,$hashTender,'original',hash('sha256','Committed after earlier snapshot'),true));}
finally{$hashOtherPdo->rollBack();$hashOtherPdo=null;}
// Another tender with identical contents must remain independent.
$otherHashTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$otherHashVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$otherHashTender));
$docs->store(1,$w,$otherHashTender,$otherHashVersion,bin2hex(random_bytes(16)),'copy.txt','final','Synthetic original bytes');
// Sysadmin may upload, but cannot bypass this content-integrity rule.
$pdo->exec("INSERT INTO user_roles(user_id,role_id) VALUES(99,99)");
$expectDuplicate(fn()=>$docs->store(99,$w,$hashTender,$hashVersion,bin2hex(random_bytes(16)),'admin-copy.txt','final','Synthetic original bytes'));
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
// Versioned originals still count; changed/new original versions are checked too.
$versionOriginal=$hashStore('versioned.txt','original','Earlier original retained');
$versionContext=$docs->versionContext(1,$w,$hashTender,$versionOriginal);
$expectDuplicate(fn()=>$docs->store(1,$w,$hashTender,$hashVersion,bin2hex(random_bytes(16)),'versioned.txt','original','Synthetic modified bytes',$versionOriginal,$versionContext['expected']));
$docs->store(1,$w,$hashTender,$hashVersion,bin2hex(random_bytes(16)),'versioned.txt','original','Later original content',$versionOriginal,$versionContext['expected']);
$expectDuplicate(fn()=>$hashStore('old-copy.txt','final','Earlier original retained'));
// Explicitly removed originals do not remain active comparison candidates.
$removedOriginal=$hashStore('remove.txt','original','Removed original content');
$docs->remove(1,$w,$hashTender,$removedOriginal,$docs->removalVersion(1,$w,$hashTender,$removedOriginal),bin2hex(random_bytes(16)));
$hashStore('result.txt','final','Removed original content');
echo "Tender content hashes: renamed copies, both directions, legacy bytes, versions, removal, batch rollback/replay, tender isolation and sysadmin rule passed.\n";
