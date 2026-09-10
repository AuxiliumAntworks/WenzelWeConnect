<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\LeadDocumentStorageService as Storage;
use App\Services\LeadDocumentService as Documents;
$pdo=domainFixture();$pdo->noisyInsertId=true;
$root=sys_get_temp_dir().'/weconnect-lead-storage-'.bin2hex(random_bytes(8));mkdir($root,0700,true);
try {
    $binary="From: mueller@example.test\r\nSubject: Größe\r\n\r\nBinär\0\xff";
    $id=Storage::storeBytes($pdo,31,'Größe.eml','message/rfc822',$binary,7,null,[],'outlook_mail_attachment',$root);
    mailCheck($id>0&&$id!==999999,'Document ID ignores audit lastInsertId');
    $row=Documents::download($pdo,31,$id,$root);
    mailSame($binary,file_get_contents($row['absolute_path']),'Binary bytes preserved');
    mailSame(strlen($binary),$row['actual_size'],'Actual file size');
    mailSame('Groesse.eml',$row['original_name'],'German umlauts transliterated in download filename');
    mailCheck(str_ends_with($row['stored_name'],'_Groesse.eml'),'Stored filename uses the same umlaut replacement');
    mailThrows(static fn()=>Documents::download($pdo,32,$id,$root),'Dokument nicht gefunden');
    Documents::delete($pdo,32,$id,0,$root);mailCheck(is_file($row['absolute_path']),'Foreign lead delete cannot remove file');
    $pdo->exec("CREATE TRIGGER fail_document BEFORE INSERT ON lead_documents BEGIN SELECT RAISE(FAIL,'forced document failure'); END");
    mailThrows(static fn()=>Storage::storeBytes($pdo,31,'Fail.eml','message/rfc822',$binary,7,null,[],'outlook_mail_attachment',$root),'forced document failure');
    mailSame(1,count(glob($root.'/storage/lead_documents/31/*')),'Failed insert cleans only new file');
    $pdo->exec('DROP TRIGGER fail_document');
    $pdo->exec("CREATE TRIGGER fail_delete BEFORE DELETE ON lead_documents BEGIN SELECT RAISE(FAIL,'forced delete failure'); END");
    mailThrows(static fn()=>Documents::delete($pdo,31,$id,0,$root),'forced delete failure');
    mailCheck(is_file($row['absolute_path']),'Failed DB deletion preserves bytes');$pdo->exec('DROP TRIGGER fail_delete');
    file_put_contents($root.'/outside.txt','keep');
    foreach (['../../outside.txt','..\\..\\outside.txt'] as $path) {mailThrows(static fn()=>Storage::absolutePath(['storage_path'=>$path],$root),'nicht gefunden');}
    symlink($root.'/outside.txt',$root.'/storage/lead_documents/31/outside.txt');
    mailThrows(static fn()=>Storage::absolutePath(['storage_path'=>'31/outside.txt'],$root),'nicht gefunden');
    $pdo->prepare('UPDATE lead_documents SET storage_path=:path WHERE id=:id')->execute([':path'=>'../../outside.txt',':id'=>$id]);
    Documents::delete($pdo,31,$id,0,$root);mailCheck(is_file($root.'/outside.txt'),'Corrupt stored path cannot delete outside file');
    mailSame(null,Documents::find($pdo,31,$id),'Stale document metadata removed');
    $pdo->beginTransaction();$queries=count($pdo->queries);
    Storage::storeBytes($pdo,31,'Transaction.eml','message/rfc822',$binary,7,null,[],'outlook_mail_attachment',$root);
    $newQueries=array_slice($pdo->queries,$queries);mailCheck(!array_filter($newQueries,static fn($sql)=>str_starts_with($sql,'CREATE TABLE')),'No implicit-commit schema DDL inside import transaction');$pdo->commit();
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) {if($file->isDir()&&!$file->isLink()){rmdir($file->getPathname());}else{unlink($file->getPathname());}}
    rmdir($root);
}
echo "lead document storage service test passed\n";
