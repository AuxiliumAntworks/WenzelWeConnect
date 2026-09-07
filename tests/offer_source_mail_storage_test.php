<?php
declare(strict_types=1);
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\OfferSourceMailStorageService;
$pdo=communicationFixture();$pdo->noisyInsertId=true;
$root=sys_get_temp_dir().'/offer-source-mail-test-'.bin2hex(random_bytes(6));mkdir($root,0770,true);
try {
    $mime="From: kunde@example.test\r\nSubject: Grüße aus Österreich\r\n\r\nOriginalgröße: 42 m²\r\n";
    $first=OfferSourceMailStorageService::store($pdo,21,$mime,'Kundenmail ÄÖÜ / Angebot',7,$root);
    $second=OfferSourceMailStorageService::store($pdo,21,$mime,'Kundenmail ÄÖÜ / Angebot',8,$root);
    mailSame(1,$first['id'],'Document identity is independent of audited lastInsertId');mailSame(2,$second['id'],'Second document gets its own identity');
    mailCheck($first['file_path']!==$second['file_path'],'Repeated imports never overwrite immutable original');
    mailSame($mime,file_get_contents($root.'/'.$first['file_path']),'Original MIME bytes unchanged');
    mailSame(hash('sha256',$mime),$first['sha256'],'Hash matches original MIME');
    $rows=$pdo->query('SELECT * FROM offer_documents ORDER BY id')->fetchAll();mailSame(7,$rows[0]['created_by'],'Explicit importing actor');mailSame(1,$rows[0]['is_immutable'],'Original marked immutable');
    $pdo->exec("CREATE TRIGGER fail_document BEFORE INSERT ON offer_documents BEGIN SELECT RAISE(ABORT,'document insert failed'); END");
    mailThrows(fn()=>OfferSourceMailStorageService::store($pdo,22,$mime,'Fehlerfall',7,$root),'document insert failed');
    $files=[];foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $file){if($file->isFile())$files[]=$file->getPathname();}
    mailSame(2,count($files),'Failed DB write cleans up only the new file');mailSame($mime,file_get_contents($root.'/'.$first['file_path']),'Cleanup preserves earlier originals');
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file){$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($root);
}
echo "offer source mail storage test passed\n";
