<?php
declare(strict_types=1);

$stageClass = getenv('TENANT_OFFER_SOURCE_MAIL_CLASS_PATH');
if (is_string($stageClass) && $stageClass !== '') require_once $stageClass;
$fileRoot = '/private/tmp/weconnect-offer-source-mail-files-'.bin2hex(random_bytes(6));
if (!mkdir($fileRoot, 0700)) throw new RuntimeException('Synthetic file root unavailable');
$created = [];
$make = static function (int $offer, string $name, string $contents) use ($fileRoot, &$created): array {
    $relative = 'storage/offer_mail_originals/2026/10/'.$offer.'/'.$name;
    $path = $fileRoot.'/'.$relative;
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) throw new RuntimeException('Synthetic mail directory unavailable');
    file_put_contents($path, $contents);
    $created[] = $path;
    return [$relative, hash('sha256', $contents), strlen($contents)];
};
[$ownPath, $ownHash, $ownSize] = $make(1, '20261015-Own-abc123.eml', "From: synthetic@example.invalid\r\n\r\nOwn mail\r\n");
[$foreignPath, $foreignHash, $foreignSize] = $make(4, '20261015-Foreign-abc123.eml', "From: foreign@example.invalid\r\n\r\nForeign mail\r\n");
[$otherPath, $otherHash, $otherSize] = $make(3, '20261015-Other-abc123.eml', "From: other@example.invalid\r\n\r\nOther mail\r\n");
[$hiddenPath, $hiddenHash, $hiddenSize] = $make(6, '20261015-Hidden-abc123.eml', "From: hidden@example.invalid\r\n\r\nHidden mail\r\n");
$linkPath = 'storage/offer_mail_originals/2026/10/1/20261015-Link-abc123.eml';
if (!symlink($fileRoot.'/'.$ownPath, $fileRoot.'/'.$linkPath)) throw new RuntimeException('Synthetic symlink unavailable');
$created[] = $fileRoot.'/'.$linkPath;
$pdo->exec('CREATE TABLE offer_documents(id INT UNSIGNED PRIMARY KEY,offer_id INT UNSIGNED,document_type VARCHAR(30),mime_type VARCHAR(100),file_path VARCHAR(500),file_name VARCHAR(255),file_size INT,sha256 CHAR(64)) ENGINE=InnoDB');
$insert = $pdo->prepare('INSERT INTO offer_documents VALUES(?, ?, "attachment", "message/rfc822", ?, ?, ?, ?)');
$insert->execute([11,1,$ownPath,'Originalmail.eml',$ownSize,$ownHash]);
$insert->execute([12,4,$foreignPath,'Foreign.eml',$foreignSize,$foreignHash]);
$insert->execute([13,3,$otherPath,'Other.eml',$otherSize,$otherHash]);
$insert->execute([14,1,'storage/offer_mail_originals/2026/10/4/20261015-Foreign-abc123.eml','wrong.eml',$foreignSize,$foreignHash]);
$insert->execute([15,1,$linkPath,'link.eml',$ownSize,$ownHash]);
$insert->execute([16,6,$hiddenPath,'hidden.eml',$hiddenSize,$hiddenHash]);
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES (?,1,'offers','action.offers.documents.download',1)")->execute([$w]);
$oldEnv=[];
foreach (['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1'] as $key=>$value) { $oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value; }
try {
    $reader = new App\Tenancy\TenantOfferSourceMail($pdo, $fileRoot);
    $read = static fn(int $id, int $actor=1, ?int $tenant=null) => $reader->download($actor,$tenant ?? $w,$id);
    $own = $read(11);
    repairAssert($own['filename']==='Originalmail.eml' && str_contains($own['binary'],'Own mail'),'Own original mail changed');
    $reject = static function (callable $call): void {try {$call();} catch (DomainException|RuntimeException) {return;} throw new RuntimeException('Expected source mail denial');};
    foreach ([0,12,13,14,15,16] as $id) $reject(fn()=>$read($id));
    $reject(fn()=>$read(11,1,$g));
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.download',0)");
    $reject(fn()=>$read(11));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");
    $reject(fn()=>$read(11));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject(fn()=>$read(11));
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$read(11));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    file_put_contents($fileRoot.'/'.$ownPath, 'Tampered mail');$reject(fn()=>$read(11));
    file_put_contents($fileRoot.'/'.$ownPath, $own['binary']);
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    repairAssert(str_contains($read(13,3)['binary'],'Other mail'),'Sysadmin without membership denied');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$read(13,3));$pdo->exec('DELETE FROM roles WHERE id=90');
    repairAssert(!$pdo->inTransaction(),'Originalmail read snapshot remained open');
    echo "Offer source mail: own file, tenant/object/path/hash boundary, live rights, account and Sysadmin passed.\n";
} finally {
    foreach ($oldEnv as $key=>$value) {if ($value===null) unset($_ENV[$key]); else $_ENV[$key]=$value;}
    $pdo->exec('DROP TABLE offer_documents');
    $pdo->prepare("DELETE FROM tenant_role_action_permissions WHERE tenant_id=? AND role_id=1 AND action_code='action.offers.documents.download'")->execute([$w]);
    foreach ($created as $file) @unlink($file);
    foreach ([1,3,4,6] as $offer) @rmdir($fileRoot.'/storage/offer_mail_originals/2026/10/'.$offer);
    foreach (['storage/offer_mail_originals/2026/10','storage/offer_mail_originals/2026','storage/offer_mail_originals','storage'] as $dir) @rmdir($fileRoot.'/'.$dir);
    @rmdir($fileRoot);
}
