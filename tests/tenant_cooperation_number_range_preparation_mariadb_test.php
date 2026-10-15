<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Auth/SysadminAccess.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantNumberService.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantCooperationNumberRangePreparation.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantCooperationNumberRangePreparation;

function preparationAssert(bool $condition,string $message):void { if(!$condition) throw new RuntimeException($message); }

$root=dirname(__DIR__);$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
preparationAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
preparationAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker missing');
$user=posix_getpwuid($uid)['name'];
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$database='weconnect_wkv_preparation_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked')");
    $pdo->exec('CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(50)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')");
    $pdo->exec('CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,1)');
    foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql'] as $file) {
        foreach(MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $w=(int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
    $g=(int)$pdo->query("SELECT id FROM app_tenants WHERE code='globalmind'")->fetchColumn();
    $pdo->exec('CREATE TABLE offer_companies(id INT UNSIGNED PRIMARY KEY,number_prefix VARCHAR(20) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offer_companies VALUES(1,'WEL')");
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL,offer_company_id INT UNSIGNED NOT NULL,offer_number VARCHAR(100) NOT NULL,created_by INT UNSIGNED NOT NULL,UNIQUE(tenant_id,id)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offers VALUES(1,$w,1,'WEL26-00584',1)");
    $pdo->exec('CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value VARCHAR(190) NOT NULL,is_active TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offer_settings VALUES('cooperation_number_next','3',1)");
    $pdo->exec('CREATE TABLE cooperation_agreements(agreement_number VARCHAR(100) PRIMARY KEY) ENGINE=InnoDB');
    (new MigrationRunner($pdo,$root.'/_database/staged/tenant-offer-foundations'))->migrate();
    $pdo->exec("INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) VALUES($w,'cooperations','KV','{prefix}{yy}-{number:5}',3),($g,'cooperations','GKV','{prefix}{yy}-{number:5}',7)");
    $service=new TenantCooperationNumberRangePreparation($pdo);
    $before=$service->inspect();
    preparationAssert($before['can_apply']&&!$before['prepared']&&$before['legacy_counter']==='3','Initial preparation state incorrect');
    preparationAssert($before['proposed']['preview']==='WKV'.date('y').'-00001','Requested WKV format incorrect');
    foreach([2,3] as $actor) {
        try {$service->apply($actor,$before['version']);throw new RuntimeException('Unauthorized actor accepted');}
        catch(DomainException) {}
    }
    preparationAssert($service->inspect()['version']===$before['version'],'Denied write changed state');
    $result=$service->apply(1,$before['version']);
    preparationAssert($result['changed']&&$result['after']['prepared'],'Preparation did not change Wenzel range');
    preparationAssert($pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='cooperation_number_next'")->fetchColumn()==='3','Active legacy counter was changed');
    preparationAssert((int)$pdo->query("SELECT next_value FROM tenant_number_ranges WHERE tenant_id=$g AND kind='cooperations'")->fetchColumn()===7,'Other tenant range was changed');
    preparationAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_operation_audit')->fetchColumn()===1,'Preparation audit missing');
    preparationAssert(!$service->apply(1,$service->inspect()['version'])['changed'],'Idempotent preparation changed state');
    try {$service->apply(1,$before['version']);throw new RuntimeException('Stale plan accepted');} catch(DomainException) {}
    $pdo->exec("INSERT INTO tenant_number_reservations(tenant_id,kind,number) VALUES($w,'cooperations','WKV".date('y')."-00001')");
    preparationAssert(!$service->inspect()['can_apply'],'Used range accepted');
    try {$service->apply(1,$service->inspect()['version']);throw new RuntimeException('Used range rewritten');} catch(DomainException) {}
    $pdo->exec("DELETE FROM tenant_number_reservations WHERE tenant_id=$w AND kind='cooperations'");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($w,1)");
    preparationAssert(!$service->inspect()['can_apply'],'Released workspace accepted');
    $pdo->exec("DELETE FROM tenant_workspace_releases WHERE tenant_id=$w");
    $pdo->exec("INSERT INTO cooperation_agreements VALUES('WKV25-00001')");
    preparationAssert(!$service->inspect()['can_apply'],'Existing WKV agreement accepted');
    $pdo->exec('DELETE FROM cooperation_agreements');
    $pdo->exec("UPDATE tenant_number_ranges SET prefix='KV',format='{prefix}{yy}-{number:5}',next_value=3 WHERE tenant_id=$w AND kind='cooperations'");
    $pdo->exec("CREATE TRIGGER wkv_audit_failure BEFORE INSERT ON tenant_operation_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try {$service->apply(1,$service->inspect()['version']);throw new RuntimeException('Failed audit committed range');} catch(PDOException) {}
    preparationAssert($pdo->query("SELECT prefix FROM tenant_number_ranges WHERE tenant_id=$w AND kind='cooperations'")->fetchColumn()==='KV','Audit failure did not roll back range');
    $pdo->exec('DROP TRIGGER wkv_audit_failure');
    preparationAssert(!$pdo->inTransaction(),'Preparation left a transaction open');
    echo "Wenzel KV range preparation: exact first number, rights, legacy isolation, idempotence, stale plan, use/release conflicts and audit rollback passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
