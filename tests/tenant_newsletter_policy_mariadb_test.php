<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void { if(str_starts_with($c,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php'; });
use App\Tenancy\{TenantNewsletterPolicy as Policy, PermissionConflict};
use App\Database\MigrationRunner;
function check(bool $ok,string $message):void { if(!$ok) throw new RuntimeException($message); }
function denied(callable $fn,string $class=DomainException::class):void { try{$fn();}catch(Throwable $e){check($e instanceof $class,'Wrong failure: '.$e->getMessage());return;}throw new RuntimeException('Expected denial'); }
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-contactgroups_1';
check(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'-offer-transition-[a-z0-9_]+$~D',$runtime)===1,'Unsafe test runtime');
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_newsletter_policy_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
$pdo->exec('USE `'.$db.'`');

$pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO users VALUES(1,'active','Sysadmin'),(2,'active','Member'),(3,'locked','Locked'),(4,'active','Superadmin')");
require __DIR__.'/support/tenant_administration_global_roles.php';
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
$pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,1),(4,2)');
foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-foundation.sql')) as $sql)$pdo->exec($sql);
// The numbered migration includes the existing newsletter ownership preparation.
foreach(App\Tenancy\NewsletterTenantScope::TABLES as $table){
    $pdo->exec('CREATE TABLE '.$table.' (id INT UNSIGNED PRIMARY KEY,name VARCHAR(190)) ENGINE=InnoDB');
}
$sql=file_get_contents(dirname(__DIR__).'/_database/migrations/384_tenant_newsletter_policy.sql');
foreach(MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);
$policy=new Policy($pdo);
check($policy->read(2)['types']===[],'Unconfigured tenant inherited permissions');
foreach([2,3,4] as $actor){denied(fn()=>$policy->load($actor,2));denied(fn()=>$policy->save($actor,2,0,['presentation']));}
check($policy->save(1,2,0,['presentation']),'Sysadmin without membership cannot configure');
check($policy->read(2)['types']===['presentation'],'Wrong Global Mind types');
check($policy->read(1)['types']===[],'Cross tenant write');
check(!$policy->save(1,2,1,['presentation','presentation']),'No-op increments revision');
denied(fn()=>$policy->save(1,2,0,['info_mail']),PermissionConflict::class);
denied(fn()=>$policy->save(1,2,1,['unknown']),InvalidArgumentException::class);
denied(fn()=>$policy->save(1,2,1,[['presentation']]),InvalidArgumentException::class);
check($policy->save(1,1,0,array_keys(Policy::TYPES)),'Wenzel configuration failed');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
denied(fn()=>$policy->save(1,2,1,['info_mail']));
check($policy->read(2)['types']===['presentation'],'Revoked role changed policy');
check((int)$pdo->query('SELECT COUNT(*) FROM tenant_newsletter_policy_audit')->fetchColumn()===2,'Audit missing or rejection audited as success');
foreach(MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);
check($policy->read(2)['types']===['presentation'],'Repeated installation changed permissions');
echo "OK: newsletter policy persistence, isolation, Sysadmin, revocation, stale writes, audit, repeatable schema\n";
} finally {$pdo->exec('DROP DATABASE `'.$db.'`');}
