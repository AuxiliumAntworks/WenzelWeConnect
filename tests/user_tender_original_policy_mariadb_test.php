<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\UserTenderOriginalPolicy as Policy;
function policyAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$uid=posix_geteuid();$runtime=(getenv('WECONNECT_TEST_MARIADB_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid);
policyAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid,'Local instance ownership');
policyAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
policyAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF','Isolated socket-only instance');
$database='weconnect_original_policy_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'`');
try {
    $pdo->exec('USE `'.$database.'`');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_SESSION=[];
    $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20),device_pairing_required TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO users VALUES(1,'active',0),(2,'active',1),(3,'active',0),(4,'locked',0)");
    $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'manager','Manager')");
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,2),(4,1)');
    $pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(50)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO permissions VALUES(1,'users.manage')");
    $pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/376_user_tender_original_documents_policy.sql');
    $pdo->exec($migration);
    policyAssert((int)$pdo->query('SELECT COUNT(*) FROM users WHERE tender_original_documents_required=1')->fetchColumn()===4,'All existing accounts remain protected');
    $save=static function(int $actor,int $target,int $value,int $expected)use($pdo):void{
        $pdo->beginTransaction();
        try {
            Policy::authorizeChange($pdo,$actor,$target,$expected);
            $pdo->prepare('UPDATE users SET tender_original_documents_required=? WHERE id=?')->execute([$value,$target]);
            $pdo->commit();
        } catch(Throwable $error) { $pdo->rollBack();throw $error; }
    };
    $save(1,2,0,1);
    policyAssert(!Policy::required(Policy::activeUser($pdo,2)),'Sysadmin without grants disables policy');
    $pdo->exec($migration);
    policyAssert(!Policy::required(Policy::activeUser($pdo,2)),'Repeat migration retains explicit exception');
    foreach([[1,2,1,1],[2,2,1,0],[4,2,1,0],[3,1,0,1]] as $args) {
        try { $save(...$args);throw new RuntimeException('Unauthorized/stale change accepted'); }
        catch(DomainException) {}
    }
    $save(3,2,1,0);
    policyAssert(Policy::required(Policy::activeUser($pdo,2)),'User manager can enable policy');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
    try { $save(1,2,0,1);throw new RuntimeException('Revoked sysadmin accepted'); } catch(DomainException) {}
    $pdo->exec("INSERT INTO users(id,status) VALUES(5,'active')");
    policyAssert(Policy::required(Policy::activeUser($pdo,5)),'New accounts default to required');
    policyAssert(!Policy::required(['tender_original_documents_required'=>'0']),'Explicit false only');
    policyAssert(Policy::required([]),'Missing migration defaults to required');
    policyAssert(Policy::required(['tender_original_documents_required'=>null]),'Null never exempts');
    $pdo->exec('UPDATE users SET tender_original_documents_required=0 WHERE id=2');
    policyAssert(!Policy::requiredFor($pdo,2),'Live exception');
    $pdo->exec('UPDATE users SET tender_original_documents_required=1 WHERE id=2');
    policyAssert(Policy::requiredFor($pdo,2),'Live reactivation');
    try {Policy::requiredFor($pdo,4);throw new RuntimeException('Locked actor accepted');} catch(DomainException) {}
    echo "user original policy MariaDB tests passed\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
