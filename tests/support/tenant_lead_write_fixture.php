<?php
declare(strict_types=1);
// The installer verifies ownership, markers, socket-only MariaDB and synthetic admin.
ob_start();require dirname(__DIR__,2).'/tools/local-test/prepare-tenant-foundation.php';ob_end_clean();
$action=$argv[1]??'';$key=$argv[2]??'';
if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new RuntimeException('Synthetic test key required');
$marker='/private/tmp/weconnect-web-'.posix_geteuid().'/lead-write-fixture-'.$key;
if($action==='setup') {
    $pdo->beginTransaction();
    $scope=$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=1 AND scope_code='leads'")->fetchColumn();
    $override=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='leads'")->fetchColumn();
    if(($scope!==false&&(int)$scope!==1)||($override!==false&&(int)$override!==3))throw new RuntimeException('Refusing to replace explicit scope/override restriction');
    if($scope===false)$pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'leads',1)");
    if($override===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'leads',3)");
    file_put_contents($marker,json_encode(['scope_created'=>$scope===false,'override_created'=>$override===false]));chmod($marker,0600);
    $pdo->commit();
} elseif($action==='cleanup' && is_file($marker)) {
    $pdo->beginTransaction();
    $statement=$pdo->prepare("SELECT id FROM leads WHERE tenant_id=1 AND source='tenant_manual' AND subject LIKE ?");
    $statement->execute(['LOCAL-LEAD-'.$key.'%']);
    foreach($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $pdo->prepare('DELETE FROM lead_entries WHERE lead_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_lead_write_audit WHERE tenant_id=1 AND lead_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM leads WHERE tenant_id=1 AND id=?')->execute([$id]);
    }
    $restore=json_decode(file_get_contents($marker),true,512,JSON_THROW_ON_ERROR);
    if($restore['override_created'])$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='leads'");
    if($restore['scope_created'])$pdo->exec("DELETE FROM tenant_permission_scopes WHERE tenant_id=1 AND scope_code='leads'");
    $pdo->commit();unlink($marker);
} else {throw new RuntimeException('Unknown action or fixture marker missing');}
