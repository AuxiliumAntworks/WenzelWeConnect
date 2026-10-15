<?php
declare(strict_types=1);

$stageClass = getenv('TENANT_OFFER_RELATED_DOCUMENT_DELETE_CLASS_PATH');
if (is_string($stageClass) && $stageClass !== '') require_once $stageClass;
$fileRoot = '/private/tmp/weconnect-offer-related-delete-'.bin2hex(random_bytes(6));
if (!mkdir($fileRoot.'/storage/lead_documents', 0700, true)
    || !mkdir($fileRoot.'/storage/customer_documents', 0700, true)) {
    throw new RuntimeException('Synthetic document root unavailable');
}
$files = [];
$make = static function (string $type, int $owner, string $name) use ($fileRoot, &$files): string {
    $dir = $fileRoot.'/storage/'.$type.'/'.$owner;
    if (!is_dir($dir) && !mkdir($dir, 0700)) throw new RuntimeException('Synthetic document directory unavailable');
    $path = $dir.'/'.$name;
    file_put_contents($path, 'Synthetic '.$name);
    $files[] = $path;
    return $owner.'/'.$name;
};
$ownLeadPath = $make('lead_documents', 101, 'own.txt');
$otherLeadPath = $make('lead_documents', 103, 'other.txt');
$foreignLeadPath = $make('lead_documents', 104, 'foreign.txt');
$historicalLeadPath = $make('lead_documents', 107, 'historical.txt');
$ownCustomerPath = $make('customer_documents', 1, 'own.pdf');
$foreignCustomerPath = $make('customer_documents', 2, 'foreign.pdf');
$badTarget = $fileRoot.'/storage/lead_documents/101/symlink.txt';
symlink($fileRoot.'/storage/lead_documents/101/own.txt', $badTarget);
$files[] = $badTarget;
$pdo->exec('CREATE TABLE lead_documents(id INT UNSIGNED PRIMARY KEY,lead_id BIGINT UNSIGNED NOT NULL,original_name VARCHAR(255),stored_name VARCHAR(255),storage_path VARCHAR(500)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE customer_documents(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,offer_id INT UNSIGNED,tenant_id INT UNSIGNED NULL,original_name VARCHAR(255),stored_name VARCHAR(255),storage_path VARCHAR(500)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(190),ip_address VARCHAR(64),user_agent VARCHAR(500),message TEXT,new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$lead = $pdo->prepare("INSERT INTO leads(id,tenant_id,customer_id,offer_id,responsible_user_id,lead_type_code,status_code,subject,source,created_at) VALUES(?,?,?,?,1,'mail','completed','Synthetic','manual',NOW())");
foreach ([[101,$w,1,1],[103,$w,1,3],[104,$g,2,4],[107,$w,2,1],[108,null,1,1],[109,$g,1,1]] as $row) $lead->execute($row);
$insertLead = $pdo->prepare('INSERT INTO lead_documents VALUES(?,?,?,?,?)');
foreach ([[11,101,'Own.txt','own.txt',$ownLeadPath],[13,103,'Other.txt','other.txt',$otherLeadPath],
    [14,104,'Foreign.txt','foreign.txt',$foreignLeadPath],[17,107,'Historical.txt','historical.txt',$historicalLeadPath],
    [18,108,'Unassigned.txt','missing.txt','108/missing.txt'],[19,109,'Cross-tenant.txt','own.txt','101/own.txt'],
    [20,101,'Symlink.txt','symlink.txt','101/symlink.txt']] as $row) $insertLead->execute($row);
$insertCustomer = $pdo->prepare('INSERT INTO customer_documents VALUES(?,?,?,?,?,?,?)');
foreach ([[21,1,1,$w,'Own.pdf','own.pdf',$ownCustomerPath],[22,2,4,$g,'Foreign.pdf','foreign.pdf',$foreignCustomerPath],
    [23,1,3,$w,'Other.pdf',null,null],[24,1,1,$w,'Letter',null,null],
    [25,1,1,null,'Unassigned.pdf','own.pdf',$ownCustomerPath],
    [26,1,1,$w,'Bad path','foreign.pdf',$foreignCustomerPath]] as $row) $insertCustomer->execute($row);
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES (?,1,'offers','action.offers.documents.remove',1)")->execute([$w]);
$oldEnv=[];
foreach (['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value) {
    $oldEnv[$key]=$_ENV[$key]??null; $_ENV[$key]=$value;
}
try {
    $service = new App\Tenancy\TenantOfferRelatedDocumentDelete($pdo, $fileRoot);
    $remove = static fn(int $offer,int $id,string $source='lead_document',int $actor=1,?int $tenant=null)
        => $service->delete($actor,$tenant ?? $w,$offer,$id,$source,'192.0.2.1','Synthetic');
    $state = static fn(): string => serialize([$pdo->query('SELECT * FROM lead_documents ORDER BY id')->fetchAll(),
        $pdo->query('SELECT * FROM customer_documents ORDER BY id')->fetchAll(),
        $pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll()]);
    $reject = static function (callable $call, string $type=DomainException::class) use ($state): void {
        $before=$state(); try {$call(); throw new LogicException('Expected rejection');}
        catch (Throwable $error) {repairAssert($error instanceof $type,'Unexpected denial '.get_class($error).': '.$error->getMessage());}
        repairAssert($before===$state(),'Denied delete changed document or audit');
    };
    foreach ([[1,13,'lead_document'],[1,14,'lead_document'],[3,13,'lead_document'],[4,14,'lead_document'],
        [1,18,'lead_document'],[1,19,'lead_document'],[1,20,'lead_document'],
        [1,22,'customer_document'],[1,23,'customer_document'],[1,25,'customer_document'],[1,26,'customer_document']] as [$offer,$id,$source]) {
        $reject(fn()=>$remove($offer,$id,$source));
    }
    $reject(fn()=>$remove(1,11,'invalid'),InvalidArgumentException::class);
    $reject(fn()=>$remove(1,11,'lead_document',1,$g));
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.remove',0)");
    $reject(fn()=>$remove(1,11)); $pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");
    $reject(fn()=>$remove(1,11)); $pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
    $reject(fn()=>$remove(1,11)); $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    $reject(fn()=>$remove(1,11)); $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("CREATE TRIGGER document_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $reject(fn()=>$remove(1,11),PDOException::class);
    repairAssert(is_file($fileRoot.'/storage/lead_documents/101/own.txt'),'Audit failure removed file');
    $pdo->exec('DROP TRIGGER document_audit_failure');
    $result=$remove(1,11);
    repairAssert($result['lead_id']===101 && $result['document_name']==='Own.txt' && $result['file_deleted']
        && !file_exists($fileRoot.'/storage/lead_documents/101/own.txt'),'Own lead delete result/file changed');
    $audit=$pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
    $data=json_decode((string)$audit['new_data'],true);
    repairAssert($audit['event_type']==='offer.related_document.deleted' && (int)$audit['user_id']===1
        && $audit['entity_id']==='1' && $data['document_source']==='lead_document'
        && $data['file_deleted']===true && (int)$data['tenant_id']===$w,'Lead audit missing');
    $result=$remove(1,17);repairAssert($result['file_deleted'] && !file_exists($fileRoot.'/storage/lead_documents/107/historical.txt'),
        'Historical same-tenant lead deletion changed');
    $result=$remove(1,21,'customer_document');
    repairAssert($result['lead_id']===0 && $result['file_deleted'] && !file_exists($fileRoot.'/storage/customer_documents/1/own.pdf'),
        'Customer document deletion changed');
    $result=$remove(1,24,'customer_document');repairAssert($result['file_deleted'],'Letter without file was rejected');
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    $result=$remove(4,14,'lead_document',3,$g);
    repairAssert($result['file_deleted'] && !file_exists($fileRoot.'/storage/lead_documents/104/foreign.txt'),
        'Sysadmin without membership denied');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');
    $reject(fn()=>$remove(4,22,'customer_document',3,$g));
    $pdo->exec('DELETE FROM roles WHERE id=90');
    repairAssert(!$pdo->inTransaction(),'Related document delete left transaction open');
    echo "Offer related document delete: tenant/offer/file boundary, atomic audit, live rights, historical link and Sysadmin passed.\n";
} finally {
    foreach ($oldEnv as $key=>$value) {if ($value===null) unset($_ENV[$key]); else $_ENV[$key]=$value;}
    $pdo->exec('DROP TABLE audit_logs'); $pdo->exec('DROP TABLE lead_documents'); $pdo->exec('DROP TABLE customer_documents');
    $pdo->exec('DELETE FROM leads WHERE id IN (101,103,104,107,108,109)');
    $pdo->prepare("DELETE FROM tenant_role_action_permissions WHERE tenant_id=? AND role_id=1 AND action_code='action.offers.documents.remove'")->execute([$w]);
    foreach ($files as $path) @unlink($path);
    foreach ([101,103,104,107] as $leadId) @rmdir($fileRoot.'/storage/lead_documents/'.$leadId);
    foreach ([1,2] as $customerId) @rmdir($fileRoot.'/storage/customer_documents/'.$customerId);
    @rmdir($fileRoot.'/storage/lead_documents'); @rmdir($fileRoot.'/storage/customer_documents');
    @rmdir($fileRoot.'/storage'); @rmdir($fileRoot);
}
