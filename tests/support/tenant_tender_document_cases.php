<?php
$pdo->exec('CREATE TABLE tender_documents(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tender_id BIGINT UNSIGNED NOT NULL,document_group VARCHAR(30),original_name VARCHAR(255),storage_path VARCHAR(500),mime_type VARCHAR(120),size_bytes BIGINT UNSIGNED,version_no INT,uploaded_by INT,created_at DATETIME)');
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-documents.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-document-removals.sql')) as $sql)$pdo->exec($sql);
$pdo->exec('CREATE TABLE tender_price_request_documents(document_id BIGINT UNSIGNED)');
$pdo->exec('CREATE TABLE tender_price_request_message_attachments(tender_document_id BIGINT UNSIGNED)');
$pdo->exec('CREATE TABLE tender_notes(document_id BIGINT UNSIGNED)');
$root=sys_get_temp_dir().'/tender-documents-'.bin2hex(random_bytes(10));mkdir($root,0700);
try{
 $docs=new App\Tenancy\TenantTenderDocuments($pdo,$root);
 $tid=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);$version=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$tid));$key=bin2hex(random_bytes(16));
 $blocked(fn()=>$docs->store(1,$w,$tid,$version,$key,'test.txt','original','Synthetic document'),'Document permission not enforced');
 $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.documents',3)");
 $doc=$docs->store(1,$w,$tid,$version,$key,'test.txt','original','Synthetic document');
 repairAssert($docs->store(1,$w,$tid,$version,$key,'test.txt','original','Synthetic document')===$doc,'Upload replay duplicated file');
 repairAssert(count($docs->listing(1,$w,$tid))===1&&$docs->download(1,$w,$tid,$doc)['bytes']==='Synthetic document','Listing/download failed');
 $blocked(fn()=>$docs->store(1,$w,$tid,$version,$key,'test.txt','original','Changed bytes'),'Changed upload replay accepted');
 $blocked(fn()=>$docs->download(1,$w,$gid,$doc),'Foreign parent accepted');
 $blocked(fn()=>$docs->download(1,$w,1,$doc),'Wrong same-tenant parent accepted');
 $pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$w AND scope_code='tenders.documents'");
 repairAssert($docs->download(1,$w,$tid,$doc)['bytes']==='Synthetic document','Read-only document access denied');
 $blocked(fn()=>$docs->store(1,$w,$tid,$version,bin2hex(random_bytes(16)),'test.txt','original','More bytes'),'Reader could upload');
 $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND scope_code='tenders.documents'");
 $path=$pdo->query('SELECT storage_path FROM tender_documents WHERE id='.$doc)->fetchColumn();
 $pdo->exec("UPDATE tender_documents SET storage_path='../outside' WHERE id=".$doc);
 $blocked(fn()=>$docs->download(1,$w,$tid,$doc),'Traversal path accepted');
 $pdo->prepare('UPDATE tender_documents SET storage_path=? WHERE id=?')->execute([$path,$doc]);
 $file=$root.'/storage/tender_documents/'.$path;chmod($file,0600);file_put_contents($file,'Altered document!!');
 $blocked(fn()=>$docs->download(1,$w,$tid,$doc),'Tampered bytes accepted');
 unlink($file);file_put_contents($root.'/outside','Synthetic document');symlink($root.'/outside',$file);
 $blocked(fn()=>$docs->download(1,$w,$tid,$doc),'Symlink file accepted');unlink($file);file_put_contents($file,'Synthetic document');
 $count=count(glob(dirname($file).'/*'));
 $pdo->exec("CREATE TRIGGER reject_document_receipt BEFORE INSERT ON tenant_tender_document_writes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 try{$docs->store(1,$w,$tid,$version,bin2hex(random_bytes(16)),'new.txt','working','New content');throw new RuntimeException('Receipt failure ignored');}catch(PDOException){}
 $pdo->exec('DROP TRIGGER reject_document_receipt');repairAssert(count(glob(dirname($file).'/*'))===$count&&count($docs->listing(1,$w,$tid))===1,'Failed upload left files/rows');
 $second=$docs->store(1,$w,$tid,$version,bin2hex(random_bytes(16)),'test.txt','original','Second document');
 $docs->store(1,$w,$tid,$version,bin2hex(random_bytes(16)),'working.txt','working','Other group');
 $zipFile=$root.'/check.zip';file_put_contents($zipFile,$docs->groupDownload(1,$w,$tid,'original')['bytes']);
 $zip=new ZipArchive();repairAssert($zip->open($zipFile)===true,'Invalid ZIP');
 repairAssert($zip->numFiles===2&&$zip->getFromName($doc.'_test.txt')==='Synthetic document'&&$zip->getFromName($second.'_test.txt')==='Second document','ZIP lost duplicate names or crossed group');$zip->close();
 $blocked(fn()=>$docs->groupDownload(1,$w,$gid,'original'),'Foreign ZIP allowed');
 $blocked(fn()=>$docs->groupDownload(1,$w,$tid,'unknown'),'Unknown group allowed');
 $blocked(fn()=>$docs->groupDownload(1,$w,$tid,'archive'),'Empty ZIP allowed');
 $pdo->exec('UPDATE tender_documents SET size_bytes=40000000 WHERE id='.$second);
 $blocked(fn()=>$docs->groupDownload(1,$w,$tid,'original'),'ZIP size limit ignored');
 $pdo->exec('UPDATE tender_documents SET size_bytes=15 WHERE id='.$second);
 $maxDocument=(int)$pdo->query('SELECT MAX(id) FROM tender_documents')->fetchColumn();
 $duplicate=$pdo->prepare("INSERT INTO tender_documents(tender_id,document_group,original_name,storage_path,size_bytes) VALUES(?,'original','limit.txt','unused',1)");
 for($n=0;$n<99;$n++)$duplicate->execute([$tid]);
 $blocked(fn()=>$docs->groupDownload(1,$w,$tid,'original'),'ZIP file count limit ignored');
 $pdo->exec('DELETE FROM tender_documents WHERE id>'.$maxDocument);
 $pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$w AND scope_code='tenders.documents'");
 repairAssert(str_starts_with($docs->groupDownload(1,$w,$tid,'original')['bytes'],'PK'),'Read-only ZIP denied');
 $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND scope_code='tenders.documents'");
 $beforeTemps=glob(sys_get_temp_dir().'/tender-zip-*');file_put_contents($file,'Corrupt document!!');
 $blocked(fn()=>$docs->groupDownload(1,$w,$tid,'original'),'Corrupt file produced partial ZIP');
 repairAssert(glob(sys_get_temp_dir().'/tender-zip-*')===$beforeTemps&&!$pdo->inTransaction(),'Failed ZIP left temporary files or transaction');file_put_contents($file,'Synthetic document');
 $removal=$docs->removalVersion(1,$w,$tid,$doc);$removeKey=bin2hex(random_bytes(16));
 $blocked(fn()=>$docs->remove(1,$w,$gid,$doc,$removal,$removeKey),'Foreign removal allowed');
 $blocked(fn()=>$docs->remove(1,$w,$tid,$doc,str_repeat('0',64),$removeKey),'Stale removal allowed');
 $pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$w AND scope_code='tenders.documents'");
 $blocked(fn()=>$docs->remove(1,$w,$tid,$doc,$removal,$removeKey),'Reader could remove');
 $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND scope_code='tenders.documents'");
 foreach(['tender_price_request_documents'=>'document_id','tender_price_request_message_attachments'=>'tender_document_id','tender_notes'=>'document_id'] as $table=>$column){
  $pdo->exec('INSERT INTO '.$table.' VALUES('.$doc.')');
  $blocked(fn()=>$docs->remove(1,$w,$tid,$doc,$removal,$removeKey),'Used document removed');$pdo->exec('DELETE FROM '.$table);
 }
 $pdo->exec("CREATE TRIGGER reject_removal BEFORE INSERT ON tenant_tender_document_removals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 try{$docs->remove(1,$w,$tid,$doc,$removal,$removeKey);throw new RuntimeException('Removal audit ignored');}catch(PDOException){}
 $pdo->exec('DROP TRIGGER reject_removal');repairAssert($docs->download(1,$w,$tid,$doc)['bytes']==='Synthetic document','Failed removal changed visibility');
 $docs->remove(1,$w,$tid,$doc,$removal,$removeKey);$docs->remove(1,$w,$tid,$doc,$removal,$removeKey);
 repairAssert(is_file($file)&&!in_array($doc,array_column($docs->listing(1,$w,$tid),'id')),'Removal deleted bytes or stayed visible');
 $blocked(fn()=>$docs->download(1,$w,$tid,$doc),'Removed download allowed');
 $blocked(fn()=>$docs->remove(1,$w,$tid,$second,$removal,$removeKey),'Removal replay changed target');
 file_put_contents($zipFile,$docs->groupDownload(1,$w,$tid,'original')['bytes']);$zip=new ZipArchive();$zip->open($zipFile);repairAssert($zip->numFiles===1&&$zip->getFromName($doc.'_test.txt')===false,'Removed entry remained in ZIP');$zip->close();
 $finalDoc=$docs->store(1,$w,$tid,$version,bin2hex(random_bytes(16)),'final.txt','final','Protected final');
 $blocked(fn()=>$docs->removalVersion(1,$w,$tid,$finalDoc),'Final removal allowed');
 $pdo->exec("UPDATE tenders SET status_code='submitted' WHERE id=".$tid);
 $blocked(fn()=>$docs->store(1,$w,$tid,$version,bin2hex(random_bytes(16)),'test.txt','original','Protected bytes'),'Submitted document state modified');
 $blocked(fn()=>$docs->remove(1,$w,$tid,$second,$removal,bin2hex(random_bytes(16))),'Submitted document removed');
 $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',0)");
 $blocked(fn()=>$docs->download(1,$w,$tid,$doc),'Document permission revocation ignored');
 $blocked(fn()=>$docs->groupDownload(1,$w,$tid,'original'),'ZIP permission revocation ignored');
 $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE scope_code='tenders.documents'");
 echo "Tender documents: rights, tenant/parent binding, binary download, replay, traversal/symlink/integrity rejection, rollback cleanup and protected stages passed.\n";
}finally{
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $entry){if($entry->isDir()&&!$entry->isLink())rmdir($entry->getPathname());else unlink($entry->getPathname());}rmdir($root);
}
