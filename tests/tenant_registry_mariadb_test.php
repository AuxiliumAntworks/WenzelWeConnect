<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_registry_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'locked')");
    foreach(['tenant-foundation.sql','tenant-registry-administration.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file) {
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    }
    $pdo->exec('INSERT INTO tenant_registry_administrators VALUES (1),(3)');
    $service=new App\Tenancy\TenantRegistry($pdo);
    $fails=static function(callable $fn,string $class): void {
        try{$fn();}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected exception: '.$e::class);return;}
        throw new RuntimeException('Expected '.$class);
    };
    $fails(fn()=>$service->load(2),DomainException::class);
    $fails(fn()=>$service->load(3),DomainException::class);
    $fails(fn()=>$service->save(2,0,0,'forbidden','Forbidden'),DomainException::class);
    $fails(fn()=>$service->save(1,0,0,'INVALID','Name'),InvalidArgumentException::class);
    $fails(fn()=>$service->save(1,0,0,'valid','  '),InvalidArgumentException::class);
    $id=$service->save(1,0,0,'registry-test','New tenant');
    $panel=$service->load(1,$id);
    repairAssert((int)$panel['target']['access_enabled']===0,'New tenant must be disabled');
    repairAssert(count($panel['history'])===1,'Creation audit missing');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM user_tenant_memberships WHERE tenant_id=$id")->fetchColumn()===0,'Unexpected membership');
    $fails(fn()=>$service->save(1,0,0,'registry-test','Duplicate'),InvalidArgumentException::class);
    $fails(fn()=>$service->save(1,$id,0,'changed','Name'),InvalidArgumentException::class);
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$id");
    $service->save(1,$id,0,'registry-test','Renamed <script>');
    $fails(fn()=>$service->save(1,$id,0,'registry-test','Stale'),App\Tenancy\PermissionConflict::class);
    $panel=$service->load(1,$id);
    repairAssert($panel['target']['name']==='Renamed <script>' && (int)$panel['target']['access_enabled']===1,'Edit changed access or failed');
    $service->save(1,$id,1,'registry-test','Renamed <script>');
    repairAssert(count($service->load(1,$id)['history'])===2,'No-op created audit');
    $pdo->exec("CREATE TRIGGER registry_audit_failure BEFORE INSERT ON tenant_registry_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test audit failure'");
    $fails(fn()=>$service->save(1,$id,1,'registry-test','Must rollback'),PDOException::class);
    $fails(fn()=>$service->save(1,0,0,'rollback','Must rollback'),PDOException::class);
    repairAssert($service->load(1,$id)['target']['name']==='Renamed <script>','Failed audit did not rollback edit');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM app_tenants WHERE code='rollback'")->fetchColumn()===0,'Failed audit did not rollback create');
    $pdo->exec('DROP TRIGGER registry_audit_failure');
    $service->save(1,$id,1,'registry-test','Renamed <script>','Portal.Example.test.');
    $panel=$service->load(1,$id);repairAssert($panel['target']['entry_domain']==='portal.example.test','Domain normalization failed');
    repairAssert(App\Tenancy\TenantDomain::tenant('PORTAL.EXAMPLE.TEST:443',false,$pdo)==='registry-test','Configured host not resolved');
    repairAssert(App\Tenancy\TenantDomain::baseUrl('registry-test',$pdo)==='https://portal.example.test','Configured canonical URL wrong');
    $other=$service->save(1,0,0,'other-test','Shared domain','PORTAL.EXAMPLE.TEST.');
    repairAssert(App\Tenancy\TenantDomain::tenant('portal.example.test',false,$pdo)===null,'Ambiguous domain resolved arbitrarily');
    $service->save(1,$other,0,'other-test','Shared domain','');
    $fails(fn()=>$service->save(1,$id,1,'registry-test','Stale domain','new.example.test'),App\Tenancy\PermissionConflict::class);
    foreach(['https://example.test','example.test/path','*.example.test','localhost','127.0.0.1','example.test:443',"bad\n.test",'foo@bar.test'] as $bad)$fails(fn()=>$service->save(1,$id,2,'registry-test','Bad domain',$bad),InvalidArgumentException::class);
    $service->save(1,$id,2,'registry-test','Renamed <script>','replacement.example.test');
    repairAssert(App\Tenancy\TenantDomain::tenant('portal.example.test',false,$pdo)===null,'Old domain still resolves');
    $service->save(1,$id,3,'registry-test','Renamed <script>','');
    repairAssert($service->load(1,$id)['target']['entry_domain']===null,'Clearing domain failed');
    $fails(fn()=>App\Tenancy\TenantDomain::baseUrl('registry-test',$pdo),DomainException::class);
    $pdo->exec('DELETE FROM tenant_registry_administrators WHERE user_id=1');
    $fails(fn()=>$service->save(1,$id,4,'registry-test','Revoked','unauthorized.example.test'),DomainException::class);
    echo "Tenant registry: authorization, creation, immutable code, validation, conflict, audit rollback and revocation passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
