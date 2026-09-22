<?php
// Included only by the guarded disposable MariaDB fixture.
foreach (['archives.view','archives.download'] as $action) {
    $pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(?,1,'offers',?,1)")->execute([$w,'action.offers.'.$action]);
}
$pdo->exec("CREATE TABLE offer_documents(id INT PRIMARY KEY,offer_id INT UNSIGNED,document_type VARCHAR(20),file_name VARCHAR(200),file_path TEXT,file_size INT,archive_event VARCHAR(30),offer_status_snapshot VARCHAR(30),sha256 CHAR(64),archived_at DATETIME,is_immutable TINYINT)");
$archiveRoot=sys_get_temp_dir().'/tenant-offer-archive-'.bin2hex(random_bytes(8));
mkdir($archiveRoot,0700);
$relative='storage/offer_pdf_archive/2026/09/1/test.pdf';
mkdir($archiveRoot.'/'.dirname($relative),0700,true);
$bytes="%PDF-1.7\nsynthetic bytes\n%%EOF\n";
file_put_contents($archiveRoot.'/'.$relative,$bytes);
$query=$pdo->prepare("INSERT INTO offer_documents VALUES(?,?,'pdf','test.pdf',?,?,'approved','approved',?,NOW(),1)");
$query->execute([1,1,$relative,strlen($bytes),hash('sha256',$bytes)]);
$query->execute([2,4,$relative,strlen($bytes),hash('sha256',$bytes)]);
$archives=new App\Tenancy\TenantOfferArchive($pdo,$archiveRoot);
try {
    repairAssert(count($archives->listing(1,$w,1)['archives'])===1,'Archive listing crossed offers');
    $fails(fn()=>$archives->listing(1,$w,4));
    $fails(fn()=>$archives->download(1,$w,1,2));
    $fails(fn()=>$archives->download(1,$g,1,1));
    repairAssert($archives->download(1,$w,1,1)['binary']===$bytes,'Archive bytes changed');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.archives.download',0)");
    repairAssert(count($archives->listing(1,$w,1)['archives'])===1,'Download denial incorrectly removed view');
    $fails(fn()=>$archives->download(1,$w,1,1));
    $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE action_code='action.offers.archives.download'");
    $pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=1");
    $fails(fn()=>$archives->download(1,$w,1,1));
    $pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=1');
    $pdo->exec('UPDATE offer_documents SET is_immutable=0 WHERE id=1');
    $fails(fn()=>$archives->download(1,$w,1,1));
    $pdo->exec('UPDATE offer_documents SET is_immutable=1 WHERE id=1');
    foreach (['storage/offer_pdf_archive/2026/09/4/test.pdf','storage/offer_pdf_archive/2026/09/1/../4/test.pdf','/etc/passwd'] as $path) {
        $pdo->prepare('UPDATE offer_documents SET file_path=? WHERE id=1')->execute([$path]);
        $fails(fn()=>$archives->download(1,$w,1,1));
    }
    $pdo->prepare('UPDATE offer_documents SET file_path=? WHERE id=1')->execute([$relative]);
    file_put_contents($archiveRoot.'/'.$relative,str_replace('synthetic','tamperxxx',$bytes));
    $fails(fn()=>$archives->download(1,$w,1,1));
    unlink($archiveRoot.'/'.$relative);
    file_put_contents($archiveRoot.'/outside.pdf',$bytes);
    symlink($archiveRoot.'/outside.pdf',$archiveRoot.'/'.$relative);
    $fails(fn()=>$archives->download(1,$w,1,1));
    unlink($archiveRoot.'/'.$relative);
    file_put_contents($archiveRoot.'/'.$relative,$bytes);
    $pdo->exec("CREATE TRIGGER fail_archive_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic archive audit failure'");
    try { $archives->download(1,$w,1,1); throw new RuntimeException('Audit failure must prevent delivery'); } catch (PDOException) {}
    repairAssert(!$pdo->inTransaction(),'Archive transaction leaked');
    $pdo->exec('DROP TRIGGER fail_archive_audit');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code='archives.download'")->fetchColumn()===1,'Failed downloads recorded as successful');
    echo "Archive reads: tenant/offer/action/hidden/immutable boundaries, byte integrity, path and symlink rejection, audit failure passed.\n";
} finally {
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($archiveRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}
    rmdir($archiveRoot);
}
