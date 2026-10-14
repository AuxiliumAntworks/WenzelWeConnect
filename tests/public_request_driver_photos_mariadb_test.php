<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/LeadTenantOwnership.php';
spl_autoload_register(static function(string $class):void { if(str_starts_with($class,'App\\')) { $file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; if(is_file($file))require_once $file; } });
use App\Database\MigrationRunner;
use App\Tenancy\LeadTenantOwnership;
function repairAssert(bool $condition,string $message): void { if(!$condition)throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = getenv('WECONNECT_LEAD_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(str_starts_with($runtime, '/private/tmp/weconnect-mariadb-'.$uid), 'Unexpected local runtime');
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');

$database='weconnect_request_photo_schema_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE public_lead_requests (id BIGINT UNSIGNED PRIMARY KEY, notes TEXT) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO public_lead_requests VALUES(1,'historical unchanged')");
    $sql=(string)file_get_contents(__DIR__.'/../_database/migrations/427_public_request_goods_return.sql');
    $pdo->exec($sql); $pdo->exec($sql);
    $old=$pdo->query('SELECT * FROM public_lead_requests WHERE id=1')->fetch();
    repairAssert($old['notes']==='historical unchanged'&&(int)$old['goods_return']===0,'Historical values changed');
    $pdo->exec("INSERT INTO public_lead_requests(id,notes) VALUES(2,'old form')");
    $pdo->exec("INSERT INTO public_lead_requests(id,notes,goods_return) VALUES(3,'return',1)");
    repairAssert((int)$pdo->query('SELECT goods_return FROM public_lead_requests WHERE id=2')->fetchColumn()===0,'Old form incompatible');
    repairAssert((int)$pdo->query('SELECT goods_return FROM public_lead_requests WHERE id=3')->fetchColumn()===1,'Return flag roundtrip failed');
    echo "Public request schema: repeatable MariaDB migration, historical data and old forms preserved, return flag roundtrip passed.\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
