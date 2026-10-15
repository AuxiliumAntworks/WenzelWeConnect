<?php
declare(strict_types=1);

$stageClass = getenv('TENANT_OFFER_CUSTOMER_DOCUMENT_CLASS_PATH');
if (is_string($stageClass) && $stageClass !== '') require_once $stageClass;
$fileRoot = '/private/tmp/weconnect-offer-customer-document-files-'.bin2hex(random_bytes(6));
if (!mkdir($fileRoot.'/storage/customer_documents', 0700, true)) throw new RuntimeException('Synthetic document root unavailable');
$created = [];
$make = static function (int $customer, string $name, string $contents) use ($fileRoot, &$created): array {
    $dir = $fileRoot.'/storage/customer_documents/'.$customer;
    if (!is_dir($dir) && !mkdir($dir, 0700)) throw new RuntimeException('Synthetic customer directory unavailable');
    $path = $dir.'/'.$name;
    file_put_contents($path, $contents);
    $created[] = $path;
    return [$customer.'/'.$name, strlen($contents)];
};
[$ownPath,$ownSize] = $make(1,'own.txt','Synthetic own customer document');
[$foreignPath,$foreignSize] = $make(2,'foreign.txt','Synthetic foreign document');
[$otherPath,$otherSize] = $make(1,'other.txt','Synthetic other offer document');
[$historicalPath,$historicalSize] = $make(2,'historical.txt','Synthetic linked document after customer change');
if (!symlink($fileRoot.'/storage/customer_documents/1/own.txt',$fileRoot.'/storage/customer_documents/1/link.txt')) throw new RuntimeException('Synthetic symlink unavailable');
$created[] = $fileRoot.'/storage/customer_documents/1/link.txt';
$pdo->exec('CREATE TABLE customer_documents(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,offer_id INT UNSIGNED,tenant_id INT UNSIGNED NULL,document_type VARCHAR(20),title VARCHAR(255),original_name VARCHAR(255),stored_name VARCHAR(255),mime_type VARCHAR(150),file_size BIGINT,storage_path VARCHAR(500)) ENGINE=InnoDB');
$insert = $pdo->prepare('INSERT INTO customer_documents VALUES(?,?,?,?,?,?,?,?,?,?,?)');
foreach ([
    [11,1,1,$w,'upload','Own','Original.pdf','own.txt','application/pdf',$ownSize,$ownPath],
    [12,2,4,$g,'upload','Foreign','Foreign.txt','foreign.txt','text/plain',$foreignSize,$foreignPath],
    [13,1,3,$w,'upload','Other','Other.txt','other.txt','text/plain',$otherSize,$otherPath],
    [14,1,1,$w,'upload','Wrong path','Wrong.txt','foreign.txt','text/plain',$foreignSize,$foreignPath],
    [15,1,1,$w,'upload','Symlink','Link.txt','link.txt','text/plain',$ownSize,'1/link.txt'],
    [16,1,6,$w,'upload','Hidden','Hidden.txt','own.txt','text/plain',$ownSize,$ownPath],
    [17,2,1,$w,'upload','Historical','Historical.txt','historical.txt','text/plain',$historicalSize,$historicalPath],
    [18,1,1,null,'upload','Legacy','Legacy.txt','own.txt','text/plain',$ownSize,$ownPath],
    [19,1,1,$g,'upload','Cross-tenant','Cross.txt','own.txt','text/plain',$ownSize,$ownPath],
    [20,1,1,$w,'letter','Letter','Letter.pdf','own.txt','application/pdf',$ownSize,$ownPath],
] as $row) $insert->execute($row);
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES (?,1,'offers','action.offers.documents.download',1)")->execute([$w]);
$oldEnv=[];
foreach (['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1'] as $key=>$value) { $oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value; }
try {
    $reader = new App\Tenancy\TenantOfferCustomerDocument($pdo,$fileRoot);
    $open = static fn(int $offer,int $id,int $actor=1,?int $tenant=null) => $reader->open($actor,$tenant ?? $w,$offer,$id);
    $own=$open(1,11);
    repairAssert($own['filename']==='Original.pdf' && $own['mime']==='application/pdf' && $own['size']===$ownSize && stream_get_contents($own['stream'])==='Synthetic own customer document','Own document content or metadata changed');
    fclose($own['stream']);
    $historical=$open(1,17);
    repairAssert(stream_get_contents($historical['stream'])==='Synthetic linked document after customer change','Historical offer-linked document was lost');
    fclose($historical['stream']);
    $reject=static function(callable $call): void {try {$call();} catch(DomainException|RuntimeException) {return;} throw new RuntimeException('Expected customer document denial');};
    foreach ([[1,0],[1,12],[1,13],[4,12],[3,13],[1,14],[1,15],[6,16],[1,18],[1,19],[1,20]] as [$offer,$id]) $reject(fn()=>$open($offer,$id));
    $reject(fn()=>$open(1,11,1,$g));
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.download',0)");$reject(fn()=>$open(1,11));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$reject(fn()=>$open(1,11));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject(fn()=>$open(1,11));$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$open(1,11));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    file_put_contents($fileRoot.'/storage/customer_documents/1/own.txt','Tampered');$reject(fn()=>$open(1,11));
    file_put_contents($fileRoot.'/storage/customer_documents/1/own.txt','Synthetic own customer document');
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    $sysadmin=$open(4,12,3,$g);repairAssert(stream_get_contents($sysadmin['stream'])==='Synthetic foreign document','Sysadmin without membership denied');fclose($sysadmin['stream']);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$open(4,12,3,$g));$pdo->exec('DELETE FROM roles WHERE id=90');
    repairAssert(!$pdo->inTransaction(),'Customer document read snapshot remained open');
    echo "Offer customer document: offer/tenant/file boundary, historical customer link, live rights, account and Sysadmin passed.\n";
} finally {
    foreach ($oldEnv as $key=>$value) {if ($value===null) unset($_ENV[$key]); else $_ENV[$key]=$value;}
    $pdo->exec('DROP TABLE customer_documents');
    $pdo->prepare("DELETE FROM tenant_role_action_permissions WHERE tenant_id=? AND role_id=1 AND action_code='action.offers.documents.download'")->execute([$w]);
    foreach ($created as $file) @unlink($file);
    foreach ([1,2] as $customerId) @rmdir($fileRoot.'/storage/customer_documents/'.$customerId);
    @rmdir($fileRoot.'/storage/customer_documents');@rmdir($fileRoot.'/storage');@rmdir($fileRoot);
}
