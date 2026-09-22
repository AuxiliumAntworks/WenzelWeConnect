<?php
declare(strict_types=1);
require __DIR__.'/support/offer_foundation_bootstrap.php';
use App\Services\OfferPdfArchiveService as Archive;
$p=foundationFixture();$root=sys_get_temp_dir().'/weconnect-archive-test-'.bin2hex(random_bytes(6));mkdir($root,0700);
$bytes="%PDF-1.7\n\0\xFFÄÖÜß\n%%EOF";
try {
    $a=Archive::snapshot($p,11,'sent',7,$bytes,'ignored-original.pdf',$root);
    $b=Archive::snapshot($p,11,'sent',8,$bytes,null,$root);
    trashSame(false,$a['file_path']===$b['file_path'],'Same PDF in same second creates independent snapshots');
    trashSame($bytes,file_get_contents($root.'/'.$a['file_path']),'Stored bytes unchanged');
    trashSame(hash('sha256',$bytes),$a['sha256'],'SHA-256');
    trashSame(0440,fileperms($root.'/'.$a['file_path'])&0777,'Archive file read-only');
    trashSame(2,Archive::count($p,11),'Archive count');trashSame(0,Archive::count($p,12),'Offer isolation');
    $rows=Archive::forOffer($p,11);trashSame([$b['id'],$a['id']],array_column($rows,'id'),'Latest ID wins equal timestamp');trashSame('accepted',$rows[0]['offer_status_snapshot'],'Snapshot stores offer status');
    [$doc,$read]=Archive::download($p,$a['id'],8,$root);trashSame($bytes,$read,'Root relative path resolves correctly');trashSame(11,$doc['offer_id'],'Download keeps offer association');
    $audit=App\Core\Audit::$events[array_key_last(App\Core\Audit::$events)];trashSame(['offer.pdf.archive.downloaded',8,'11'],[$audit['event'],$audit['userId'],$audit['id']],'Download audit actor and offer');
    $file=$root.'/'.$a['file_path'];chmod($file,0640);file_put_contents($file,'%PDF changed');trashThrows(fn()=>Archive::download($p,$a['id'],7,$root),'Prüfsumme stimmt nicht. Die Archivdatei wurde verändert.');
    file_put_contents($file,'not PDF');trashThrows(fn()=>Archive::download($p,$a['id'],7,$root),'Archivdatei ist beschädigt.');
    unlink($file);trashThrows(fn()=>Archive::download($p,$a['id'],7,$root),'Archivdatei ist am Host nicht verfügbar.');
    mkdir($root.'/outside');file_put_contents($root.'/outside/leak.pdf',$bytes);symlink($root.'/outside/leak.pdf',$file);
    trashThrows(fn()=>Archive::download($p,$a['id'],7,$root),'Archivdatei ist am Host nicht verfügbar.');
    trashThrows(fn()=>Archive::download($p,999,7,$root),'PDF-Archivstand nicht gefunden.');
    trashThrows(fn()=>Archive::snapshot($p,0,'sent',7,$bytes,null,$root),'Angebot für PDF-Archiv fehlt.');
    trashThrows(fn()=>Archive::snapshot($p,999,'sent',7,$bytes,null,$root),'Angebot für PDF-Archiv nicht gefunden.');
    trashThrows(fn()=>Archive::snapshot($p,11,'sent',7,'broken',null,$root),'PDF-Archivstand ist ungültig.');
    $countFiles=static fn()=>count(glob(Archive::root($root).'/*/*/11/*')?:[]);
    $before=$countFiles();$p->failure='INSERT INTO offer_documents';trashThrows(fn()=>Archive::snapshot($p,11,'approved',7,$bytes,null,$root),'Test database failure');$p->failure='';trashSame($before,$countFiles(),'DB failure removes newly written file');
    $snapshot=Archive::snapshot($p,11,'unknown',null,$bytes,null,$root);trashSame('snapshot',$snapshot['event'],'Unknown event normalizes');
    $p->exec('ALTER TABLE offer_documents DROP COLUMN is_immutable');$before=$countFiles();trashThrows(fn()=>Archive::snapshot($p,11,'sent',7,$bytes,null,$root),'Migration 174_offer_pdf_archives.sql wurde noch nicht vollständig ausgeführt.');trashSame($before,$countFiles(),'Missing migration leaves no orphan file');
    $p->exec('ALTER TABLE offer_documents DROP COLUMN archive_event');trashSame([],Archive::forOffer($p,11),'Missing archive schema list fallback');trashSame(0,Archive::count($p,11),'Missing archive schema count fallback');
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as$f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);
}
echo "offer PDF archive service test passed\n";

$_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='1';
foreach ([fn()=>Archive::snapshot($p,11,'approved',7,$bytes),fn()=>Archive::download($p,1,7),fn()=>Archive::forOffer($p,11),fn()=>Archive::count($p,11)] as $legacyCall) {
    try { $legacyCall(); throw new RuntimeException('Unscoped tenant archive access allowed'); } catch (DomainException) {}
}
unset($_ENV['APP_ENV'],$_ENV['TENANT_OFFER_READS']);
echo "legacy PDF archive tenant guards passed\n";
