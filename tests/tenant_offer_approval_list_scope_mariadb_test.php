<?php
declare(strict_types=1);
// Paket C-II-d, D11 (12.11.2026): "Meine Freigaben" in the tenant offer mode. Synthetic data in an own random database
// of the isolated local MariaDB (socket only); the database is dropped afterwards. Native prepares as in production.
require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Tenancy\TenantOfferApprovalListScope;

function approvalScopeAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
approvalScopeAssert(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
approvalScopeAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not the isolated local instance');
$database = 'weconnect_approval_scope_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE wenzel_contacts (id INT UNSIGNED PRIMARY KEY, name VARCHAR(100), email VARCHAR(190), is_active TINYINT(1) NOT NULL DEFAULT 1)');
    $pdo->exec('CREATE TABLE tenant_internal_contacts (tenant_id INT UNSIGNED NOT NULL, contact_id INT UNSIGNED NOT NULL, PRIMARY KEY(tenant_id, contact_id))');
    $pdo->exec('CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY, tenant_id INT UNSIGNED NOT NULL, approval_status VARCHAR(30) NULL)');
    $pdo->exec('CREATE TABLE offer_approvals (id INT UNSIGNED PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, approver_contact_id INT UNSIGNED NOT NULL, status VARCHAR(20) NOT NULL)');
    // Contacts: 10 linked (tenant 3), 12 e-mail match (tenant 3), 13 same e-mail but only tenant 1, 14 inactive, 15 other person.
    $pdo->exec("INSERT INTO wenzel_contacts VALUES (10,'Linked','linked@example.test',1),(12,'Mail','user@example.test',1),(13,'Mail Wenzel','user@example.test',1),(14,'Inactive','user@example.test',0),(15,'Other','other@example.test',1),(16,'Linked foreign','x@example.test',1)");
    $pdo->exec('INSERT INTO tenant_internal_contacts VALUES (3,10),(3,12),(1,13),(3,14),(3,15),(1,16)');
    $pdo->exec("INSERT INTO offers VALUES (100,3,'requested'),(101,3,'requested'),(102,3,'approved'),(103,3,'requested'),(104,3,'requested'),(105,1,'requested'),(106,3,NULL)");
    $pdo->exec("INSERT INTO offer_approvals VALUES (1,100,10,'pending'),(2,101,15,'pending'),(3,102,10,'pending'),(4,103,12,'approved'),(5,104,12,'pending'),(6,105,13,'pending'),(7,106,10,'pending')");
    $list = static function (array $scope, int $tenant) use ($pdo): array {
        $statement = $pdo->prepare('SELECT o.id FROM offers o WHERE o.tenant_id=:list_tenant AND '.implode(' AND ', $scope['where']).' ORDER BY o.id');
        $statement->execute($scope['params'] + [':list_tenant'=>$tenant]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    };

    $user = ['id'=>7, 'wenzel_contact_id'=>10, 'email'=>'user@example.test', 'username'=>'User@Example.test'];
    $scope = TenantOfferApprovalListScope::forUser($pdo, $user, 3);
    approvalScopeAssert($scope['contactIds'] === [10, 12], 'Linked and e-mail matched active internal contacts of the tenant only: '.json_encode($scope['contactIds']));
    approvalScopeAssert($list($scope, 3) === [100, 104], 'Only requested offers with a pending row of the user: '.json_encode($list($scope, 3)));

    $scope = TenantOfferApprovalListScope::forUser($pdo, ['id'=>8, 'wenzel_contact_id'=>16, 'email'=>'nobody@example.test'], 3);
    approvalScopeAssert($scope['contactIds'] === [] && $list($scope, 3) === [], 'Linked contact of another tenant gives an empty list');

    $scope = TenantOfferApprovalListScope::forUser($pdo, ['id'=>9, 'email'=>'', 'username'=>'not-an-email'], 3);
    approvalScopeAssert($scope['where'] === ['1=0'] && $list($scope, 3) === [], 'Without reviewer identity nothing is listed');

    $scope = TenantOfferApprovalListScope::forUser($pdo, ['id'=>7, 'email'=>'user@example.test'], 1);
    approvalScopeAssert($scope['contactIds'] === [13] && $list($scope, 1) === [105], 'Same rule per tenant (tenant 1)');

    $pdo->exec('DROP TABLE tenant_internal_contacts');
    approvalScopeAssert(TenantOfferApprovalListScope::forUser($pdo, $user, 3)['where'] === ['1=0'], 'Missing tenant contact table closes the filter');
    echo "tenant_offer_approval_list_scope_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
