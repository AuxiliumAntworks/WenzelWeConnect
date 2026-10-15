<?php
declare(strict_types=1);

$stageClass = getenv('TENANT_OFFER_LEAD_DOCUMENT_CLASS_PATH');
if (is_string($stageClass) && $stageClass !== '') require_once $stageClass;
$fileRoot = '/private/tmp/weconnect-offer-lead-document-files-'.bin2hex(random_bytes(6));
if (!mkdir($fileRoot.'/storage/lead_documents', 0700, true)) throw new RuntimeException('Synthetic document root unavailable');
$created = [];
$make = static function (int $lead, string $name, string $contents) use ($fileRoot, &$created): array {
    $dir = $fileRoot.'/storage/lead_documents/'.$lead;
    if (!is_dir($dir) && !mkdir($dir, 0700)) throw new RuntimeException('Synthetic lead directory unavailable');
    $path = $dir.'/'.$name;
    file_put_contents($path, $contents);
    $created[] = $path;
    return [$lead.'/'.$name, strlen($contents)];
};
[$ownPath,$ownSize] = $make(101,'own.txt','Synthetic own lead document');
[$foreignPath,$foreignSize] = $make(104,'foreign.txt','Synthetic foreign document');
[$otherPath,$otherSize] = $make(103,'other.txt','Synthetic other offer document');
[$hiddenPath,$hiddenSize] = $make(106,'hidden.txt','Synthetic hidden document');
[$differentCustomerPath,$differentCustomerSize] = $make(107,'different-customer.txt','Synthetic linked document after customer change');
[$legacyPath,$legacySize] = $make(108,'legacy.txt','Synthetic legacy document');
if (!symlink($fileRoot.'/storage/lead_documents/101/own.txt',$fileRoot.'/storage/lead_documents/101/link.txt')) throw new RuntimeException('Synthetic symlink unavailable');
$created[] = $fileRoot.'/storage/lead_documents/101/link.txt';
$pdo->exec('CREATE TABLE lead_documents(id INT UNSIGNED PRIMARY KEY,lead_id BIGINT UNSIGNED NOT NULL,original_name VARCHAR(255),stored_name VARCHAR(255),mime_type VARCHAR(150),file_size BIGINT,storage_path VARCHAR(500)) ENGINE=InnoDB');
$lead = $pdo->prepare("INSERT INTO leads(id,tenant_id,customer_id,offer_id,responsible_user_id,lead_type_code,status_code,subject,source,created_at) VALUES(?,?,?,?,1,'mail','completed','Synthetic','manual',NOW())");
foreach ([[101,$w,1,1],[104,$g,2,4],[103,$w,1,3],[106,$w,1,6],[107,$w,2,1],[108,null,1,1],[109,$g,1,1]] as $row) $lead->execute($row);
$document = $pdo->prepare('INSERT INTO lead_documents VALUES(?,?,?,?,?,?,?)');
$document->execute([11,101,'Original.pdf','own.txt','application/pdf',$ownSize,$ownPath]);
$document->execute([12,104,'Foreign.txt','foreign.txt','text/plain',$foreignSize,$foreignPath]);
$document->execute([13,103,'Other.txt','other.txt','text/plain',$otherSize,$otherPath]);
$document->execute([14,101,'Wrong path.txt','foreign.txt','text/plain',$foreignSize,'104/foreign.txt']);
$document->execute([15,101,'Link.txt','link.txt','text/plain',$ownSize,'101/link.txt']);
$document->execute([16,106,'Hidden.txt','hidden.txt','text/plain',$hiddenSize,$hiddenPath]);
$document->execute([17,107,'Linked after customer change.txt','different-customer.txt','text/plain',$differentCustomerSize,$differentCustomerPath]);
$document->execute([18,108,'Legacy.txt','legacy.txt','text/plain',$legacySize,$legacyPath]);
$document->execute([19,109,'Wrong tenant.txt','own.txt','text/plain',$ownSize,'101/own.txt']);
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES (?,1,'offers','action.offers.documents.download',1)")->execute([$w]);
$oldEnv=[];
foreach (['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1'] as $key=>$value) { $oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value; }
try {
    $reader = new App\Tenancy\TenantOfferLeadDocument($pdo,$fileRoot);
    $open = static fn(int $offer,int $id,int $actor=1,?int $tenant=null) => $reader->open($actor,$tenant ?? $w,$offer,$id);
    $own = $open(1,11);
    repairAssert($own['filename']==='Original.pdf' && $own['mime']==='application/pdf' && $own['size']===$ownSize && stream_get_contents($own['stream'])==='Synthetic own lead document','Own document content or metadata changed');
    fclose($own['stream']);
    $historical = $open(1,17);
    repairAssert(stream_get_contents($historical['stream'])==='Synthetic linked document after customer change','Historical offer-linked lead document was lost');
    fclose($historical['stream']);
    $reject = static function(callable $call): void {try {$call();} catch(DomainException|RuntimeException) {return;} throw new RuntimeException('Expected lead document denial');};
    foreach ([[1,0],[1,12],[1,13],[4,12],[3,13],[1,14],[1,15],[6,16],[1,18],[1,19]] as [$offer,$id]) $reject(fn()=>$open($offer,$id));
    $reject(fn()=>$open(1,11,1,$g));
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.download',0)");$reject(fn()=>$open(1,11));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$reject(fn()=>$open(1,11));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject(fn()=>$open(1,11));$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$open(1,11));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    file_put_contents($fileRoot.'/storage/lead_documents/101/own.txt','Tampered');$reject(fn()=>$open(1,11));
    file_put_contents($fileRoot.'/storage/lead_documents/101/own.txt','Synthetic own lead document');
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    $sysadmin=$open(4,12,3,$g);repairAssert(stream_get_contents($sysadmin['stream'])==='Synthetic foreign document','Sysadmin without membership denied');fclose($sysadmin['stream']);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$open(4,12,3,$g));$pdo->exec('DELETE FROM roles WHERE id=90');
    repairAssert(!$pdo->inTransaction(),'Lead document read snapshot remained open');
    echo "Offer lead document: offer/tenant/file boundary, historical customer link, live rights, account and Sysadmin passed.\n";
} finally {
    foreach ($oldEnv as $key=>$value) {if ($value===null) unset($_ENV[$key]); else $_ENV[$key]=$value;}
    $pdo->exec('DROP TABLE lead_documents');
    $pdo->exec('DELETE FROM leads WHERE id IN (101,103,104,106,107,108,109)');
    $pdo->prepare("DELETE FROM tenant_role_action_permissions WHERE tenant_id=? AND role_id=1 AND action_code='action.offers.documents.download'")->execute([$w]);
    foreach ($created as $file) @unlink($file);
    foreach ([101,103,104,106,107,108] as $leadId) @rmdir($fileRoot.'/storage/lead_documents/'.$leadId);
    @rmdir($fileRoot.'/storage/lead_documents');@rmdir($fileRoot.'/storage');@rmdir($fileRoot);
}
