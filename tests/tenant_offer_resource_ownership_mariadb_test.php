<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferResources.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferResourceOwnership.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantOfferResourceOwnership;
use App\Tenancy\TenantOfferResources;

function ownershipAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$root = dirname(__DIR__);
$uid = posix_geteuid();
$runtime = getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
ownershipAssert(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Invalid synthetic runtime');
ownershipAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
ownershipAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
ownershipAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Server is not the isolated local instance');
$database = 'weconnect_offer_ownership_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO users VALUES(1),(2)');
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $tenants = $pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $wenzel = (int)$tenants['wenzel'];
    $globalMind = (int)$tenants['globalmind'];
    $pdo->exec("CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL,UNIQUE(tenant_id,id)) ENGINE=InnoDB");
    $pdo->exec('CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $runner = new MigrationRunner($pdo, $root.'/_database/staged/tenant-offer-foundations');
    ownershipAssert(count($runner->migrate()) === 1, 'Foundation package not installed');
    foreach (TenantOfferResources::TABLES as $table) {
        $pdo->exec('CREATE TABLE `'.$table.'`(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
        $pdo->exec('INSERT INTO `'.$table.'` VALUES(1),(2)');
    }

    // Two rows per tenant-scoped kind; global catalogs (C14: incl. zone models) are never registered.
    $scoped = 2 * (count(TenantOfferResources::TABLES) - count(TenantOfferResources::GLOBAL_KINDS));
    $service = new TenantOfferResourceOwnership($pdo);
    $plan = $service->inspect();
    ownershipAssert($plan['can_apply'] && $plan['totals']['source'] === $scoped && $plan['totals']['missing'] === $scoped, 'Initial ownership plan is wrong');
    ownershipAssert($plan['ready_workspaces'] === 0 && $plan['existing_grants'] === 0, 'Initial activation state is wrong');
    $result = $service->apply();
    ownershipAssert($result['inserted']['total'] === $scoped, 'Not all existing resources were assigned');
    ownershipAssert($result['after']['totals']['owned_by_target'] === $scoped && $result['after']['totals']['missing'] === 0, 'Ownership verification failed');
    ownershipAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_resource_grants')->fetchColumn() === 0, 'Implicit resource grant created');
    ownershipAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_workspace_releases WHERE is_ready=1')->fetchColumn() === 0, 'Workspace activated');
    $access = new TenantOfferResources($pdo);
    foreach (TenantOfferResources::TABLES as $kind => $_) {
        ownershipAssert($access->permitted($wenzel, $kind, 1), 'Wenzel cannot use assigned resource: '.$kind);
        ownershipAssert($access->permitted($globalMind, $kind, 1)===TenantOfferResources::isGlobal($kind), 'Global/scoped resource boundary wrong: '.$kind);
    }
    ownershipAssert($service->apply()['inserted']['total'] === 0, 'Idempotent rerun inserted rows');
    ownershipAssert(count($plan['global_catalogs'])===count(TenantOfferResources::GLOBAL_KINDS),'Global catalogs absent from inventory');
    foreach(TenantOfferResources::GLOBAL_KINDS as $kind)ownershipAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_resources WHERE resource_kind=".$pdo->quote($kind))->fetchColumn()===0,'Global catalog registered by ownership tool');
    $pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',1,$globalMind)");
    $legacyGlobal=$pdo->query("SELECT * FROM tenant_offer_resources WHERE resource_kind='block'")->fetchAll();
    ownershipAssert($service->apply()['inserted']['total']===0&&$legacyGlobal===$pdo->query("SELECT * FROM tenant_offer_resources WHERE resource_kind='block'")->fetchAll(),'Existing global registry rewritten or blocks scoped assignment');

    $pdo->prepare("INSERT INTO tenant_offer_resource_grants(resource_kind,resource_id,tenant_id,created_by) VALUES('template',1,?,1)")->execute([$globalMind]);
    ownershipAssert($service->apply()['inserted']['total'] === 0 && $access->permitted($globalMind, 'template', 1), 'Explicit grant changed during rerun');
    $pdo->prepare("UPDATE tenant_offer_resources SET owner_tenant_id=? WHERE resource_kind='tariff' AND resource_id=1")->execute([$globalMind]);
    ownershipAssert(!$service->inspect()['can_apply'], 'Foreign ownership conflict was accepted');
    try {
        $service->apply();
        throw new RuntimeException('Conflicting ownership was overwritten');
    } catch (DomainException) {
    }
    ownershipAssert((int)$pdo->query("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='tariff' AND resource_id=1")->fetchColumn() === $globalMind, 'Conflicting owner changed');
    // A globally usable block must never make its linked private matrix global.
    require_once $root.'/app/Tenancy/TenantOfferPdfCatalogs.php';
    $pdo->exec('ALTER TABLE offer_blocks ADD default_data_json TEXT');
    $pdo->exec("UPDATE offer_blocks SET default_data_json='{\"tariff_set_id\":1}' WHERE id=1");
    $pdo->exec('CREATE TABLE freight_tariff_zones(id INT PRIMARY KEY,tariff_set_id INT)');
    $pdo->exec('CREATE TABLE freight_tariff_price_rows(id INT PRIMARY KEY,tariff_set_id INT)');
    $pdo->exec('CREATE TABLE freight_tariff_prices(id INT PRIMARY KEY,tariff_set_id INT,zone_id INT,price_row_id INT,net_price DECIMAL(12,2))');
    $pdo->exec('INSERT INTO freight_tariff_zones VALUES(1,1);INSERT INTO freight_tariff_price_rows VALUES(1,1);INSERT INTO freight_tariff_prices VALUES(1,1,1,1,25)');
    $catalog = new App\Tenancy\TenantOfferPdfCatalogs($pdo);
    $capture = static function(int $tenant) use ($pdo,$catalog):array {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
        try { return $catalog->capture($tenant,['offer'=>['tenant_id'=>$tenant],'offer_block_instances'=>[['block_id'=>1]]]); }
        finally { $pdo->rollBack(); }
    };
    $beforeGlobal=$pdo->query('SELECT * FROM tenant_offer_resources ORDER BY resource_kind,resource_id')->fetchAll();
    try { $capture($wenzel);throw new RuntimeException('Global block exposed foreign tariff'); } catch (DomainException) {}
    $captured=$capture($globalMind);
    ownershipAssert(isset($captured['block'][1],$captured['tariff'][1]),'Global block/private owned tariff cannot be captured');
    $pdo->prepare("INSERT INTO tenant_offer_resource_grants(resource_kind,resource_id,tenant_id,created_by) VALUES('tariff',1,?,1)")->execute([$wenzel]);
    ownershipAssert(isset($capture($wenzel)['tariff'][1]),'Explicit private tariff grant ignored through global block');
    $pdo->prepare("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='tariff' AND resource_id=1 AND tenant_id=?")->execute([$wenzel]);
    try { $capture($wenzel);throw new RuntimeException('Revoked tariff exposed through global block'); } catch (DomainException) {}
    ownershipAssert($beforeGlobal===$pdo->query('SELECT * FROM tenant_offer_resources ORDER BY resource_kind,resource_id')->fetchAll(),'PDF capture mutated registrations');
    echo "Global PDF references: shared block retains transitive private-tariff ownership, explicit grant/revocation and read-only preservation.\n";
    echo "Tenant offer resource ownership: preview, five scoped kinds only, four global catalogs without registrations, isolation, grants, idempotency and conflict stop passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
