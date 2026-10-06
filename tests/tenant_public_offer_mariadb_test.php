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
$runtime = getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(str_starts_with($runtime,'/private/tmp/weconnect-mariadb-'.$uid), 'Local runtime path mismatch');
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_public_links_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE app_tenants (id INT UNSIGNED PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),access_enabled TINYINT,entry_domain VARCHAR(253))");
    $pdo->exec("CREATE TABLE tenant_workspace_releases (tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)");
    $pdo->exec("CREATE TABLE customers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED,name VARCHAR(100))");
    $pdo->exec("CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED,customer_id INT UNSIGNED,offer_number VARCHAR(50),title VARCHAR(100),status VARCHAR(20),offer_date DATE,valid_until DATE,hidden_at DATETIME,public_access_token CHAR(48),public_access_enabled TINYINT,UNIQUE(tenant_id,id)) ENGINE=InnoDB");
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-offer-public-links.sql')) as $sql)$pdo->exec($sql);
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1,'weconnect.wenzel-logistics.com'),(2,'globalmind','GlobalMind',1,'weconnect.global-mind.at')");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1)");
    $pdo->exec("INSERT INTO customers VALUES(1,1,'Local customer'),(2,2,'Other customer')");
    require __DIR__.'/support/tenant_customer_relation_fixture.php';
    $token=bin2hex(random_bytes(24));$hash=hash('sha256',$token);
    $s=$pdo->prepare("INSERT INTO offers VALUES(1,1,1,'TEST','Synthetic','draft',NULL,NULL,NULL,?,1)");$s->execute([$token]);
    $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
    $find=fn($host='127.0.0.1:8088')=>App\Tenancy\TenantPublicOfferAccess::find($pdo,$token,$host);
    repairAssert($find()===null,'Unbound token accepted');
    $s=$pdo->prepare('INSERT INTO tenant_offer_public_links(token_hash,tenant_id,offer_id) VALUES(?,1,1)');$s->execute([$hash]);
    repairAssert($find()===null,'Disabled link accepted');
    $pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
    repairAssert((int)$find()['id']===1,'Bound link denied');
    repairAssert($find('weconnect.wenzel-logistics.com')!==null,'Canonical Wenzel host denied');
    foreach(['weconnect.global-mind.at','evil.test','weconnect.wenzel-logistics.com.evil.test'] as $host)repairAssert($find($host)===null,'Wrong host accepted');
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.wenzel-logistics.com' WHERE id=2");
    repairAssert($find('weconnect.wenzel-logistics.com')!==null,'Shared canonical host denied');
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.global-mind.at' WHERE id=2");
    foreach([['offers','hidden_at=NOW()','hidden_at=NULL'],['offers','public_access_enabled=0','public_access_enabled=1'],['app_tenants','access_enabled=0','access_enabled=1'],['tenant_workspace_releases','is_ready=0','is_ready=1']] as [$table,$deny,$restore]){
        $pdo->exec("UPDATE $table SET $deny");repairAssert($find()===null,'Revocation failed: '.$deny);$pdo->exec("UPDATE $table SET $restore");repairAssert($find()!==null,'Restore failed');
    }
    $pdo->exec('UPDATE offers SET customer_id=2');repairAssert($find()!==null,'Shared customer identity was treated as tenant ownership');$pdo->exec('UPDATE offers SET customer_id=1');
    $pdo->exec("UPDATE offers SET public_access_token=REPEAT('a',48)");repairAssert($find()===null,'Rotated token accepted');
    foreach(['','bad',strtoupper($token),$token.'x'] as $invalid)repairAssert(App\Tenancy\TenantPublicOfferAccess::find($pdo,$invalid,'127.0.0.1:8088')===null,'Invalid token accepted');
    $s=$pdo->prepare('UPDATE offers SET public_access_token=?');$s->execute([$token]);
    repairAssert($find()!==null,'Positive control before flag tests failed');
    repairAssert(App\Services\OfferPortalTokenService::token($pdo,1)==='','Legacy token creation allowed');
    repairAssert(App\Services\OfferPortalTokenService::find($pdo,$token)===null,'Legacy token lookup allowed');
    $called=false;
    $callback=function()use(&$called){$called=true;};
    repairAssert(App\Services\OfferPortalActionService::apply($pdo,$token,['action'=>'accept'],[],null,$callback,$callback)===['error'=>'tenant_workflow_unavailable']&&!$called,'Legacy action side effects allowed');
    foreach(['TENANT_PUBLIC_OFFER_LINKS','TENANT_OFFER_READS'] as $flag){$_ENV[$flag]='0';repairAssert($find()===null,'Flag bypass');$_ENV[$flag]='1';}
    $_ENV['APP_ENV']='production';repairAssert($find()===null,'Production pilot enabled');
    if(defined('TENANT_PUBLIC_OFFER_PHOTOS_TEST'))require __DIR__.'/support/tenant_public_offer_photo_cases.php';
    if(defined('TENANT_PUBLIC_OFFER_RESPONSES_TEST'))require __DIR__.'/support/tenant_public_offer_response_cases.php';
    echo "Public links: explicit binding, host, tenant, workspace, shared customer identity, token, trash and pilot gates passed.\n";
} finally { if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`'); }
