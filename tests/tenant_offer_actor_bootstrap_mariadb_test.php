<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferActorBootstrap.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantOfferActorBootstrap;

function actorBootstrapAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$root = dirname(__DIR__);
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
actorBootstrapAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
actorBootstrapAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
actorBootstrapAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Server is not the isolated local instance');
$database = 'weconnect_offer_actors_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status ENUM('active','disabled') NOT NULL,wenzel_contact_id INT UNSIGNED NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES(1,'active',11),(2,'active',12),(3,'active',NULL)");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $tenants = $pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $wenzel = (int)$tenants['wenzel'];
    $globalMind = (int)$tenants['globalmind'];
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$wenzel,'active'),(2,$wenzel,'active'),(3,$globalMind,'active')");
    $pdo->exec("CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL,created_by INT UNSIGNED NOT NULL,UNIQUE(tenant_id,id)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offers VALUES(1,$wenzel,1),(2,$wenzel,2)");
    $pdo->exec('CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY,is_active TINYINT NOT NULL) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO wenzel_contacts VALUES(11,1),(12,0)');
    $pdo->exec("CREATE TABLE offer_contact_assignments(offer_id INT UNSIGNED,contact_id INT UNSIGNED,assignment_role VARCHAR(30),PRIMARY KEY(offer_id,contact_id,assignment_role)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offer_contact_assignments VALUES(1,11,'sales'),(2,12,'processor')");
    $runner = new MigrationRunner($pdo, $root.'/_database/staged/tenant-offer-foundations');
    actorBootstrapAssert(count($runner->migrate()) === 1, 'Foundation package not installed');

    $service = new TenantOfferActorBootstrap($pdo);
    $plan = $service->inspect();
    actorBootstrapAssert($plan['can_apply'] && $plan['internal_contacts']['missing'] === 2 && $plan['creators']['missing'] === 2 && $plan['sales_assignments']['missing'] === 1, 'Initial actor plan is wrong');
    $result = $service->apply();
    actorBootstrapAssert($result['inserted'] === ['internal_contacts'=>2,'creators'=>2,'sales_assignments'=>1,'total'=>5], 'Unexpected actor inserts');
    actorBootstrapAssert($result['after']['internal_contacts']['missing'] === 0 && $result['after']['creators']['missing'] === 0 && $result['after']['sales_assignments']['missing'] === 0, 'Actor verification failed');
    actorBootstrapAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_workspace_releases WHERE is_ready=1')->fetchColumn() === 0, 'Workspace activated');
    actorBootstrapAssert($service->apply()['inserted']['total'] === 0, 'Idempotent rerun inserted rows');

    $pdo->exec("UPDATE tenant_offer_creators SET user_id=2 WHERE offer_id=1");
    actorBootstrapAssert(!$service->inspect()['can_apply'], 'Creator conflict was accepted');
    try {
        $service->apply();
        throw new RuntimeException('Creator conflict was overwritten');
    } catch (DomainException) {
    }
    actorBootstrapAssert((int)$pdo->query('SELECT user_id FROM tenant_offer_creators WHERE offer_id=1')->fetchColumn() === 2, 'Creator conflict changed');
    echo "Tenant offer actor bootstrap: contacts, immutable creators, sales assignments, idempotency and conflict stop passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
