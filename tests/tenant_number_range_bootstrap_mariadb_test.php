<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantNumberService.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantNumberRangeBootstrap.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantNumberRangeBootstrap;

function numberBootstrapAssert(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
$root=dirname(__DIR__);$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
numberBootstrapAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
numberBootstrapAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker missing');
$user=posix_getpwuid($uid)['name'];$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$database='weconnect_number_bootstrap_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');$pdo->exec('INSERT INTO users VALUES(1)');
    foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql'] as $file)foreach(MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    $w=(int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
    $pdo->exec('CREATE TABLE offer_companies(id INT UNSIGNED PRIMARY KEY,number_prefix VARCHAR(20) NOT NULL) ENGINE=InnoDB');$pdo->exec("INSERT INTO offer_companies VALUES(1,'WEL')");
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL,offer_company_id INT UNSIGNED NOT NULL,offer_number VARCHAR(100) NOT NULL,created_by INT UNSIGNED NOT NULL,UNIQUE(tenant_id,id)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offers VALUES(1,$w,1,'AN26-00001',1),(2,$w,1,'WEL26-00584',1)");
    $pdo->exec('CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value VARCHAR(190) NOT NULL,is_active TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB');
    $settings=['offer_number_prefix'=>'AN','offer_number_format'=>'AN{yy}-{number:5}','offer_number_next'=>'585','customer_number_prefix'=>'K','customer_number_format'=>'K{number:5}','customer_number_next'=>'15726','cooperation_number_prefix'=>'','cooperation_number_format'=>'KV{yy}-{number:5}','cooperation_number_next'=>'3'];
    $statement=$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)');foreach($settings as $key=>$value)$statement->execute([$key,$value]);
    $runner=new MigrationRunner($pdo,$root.'/_database/staged/tenant-offer-foundations');numberBootstrapAssert(count($runner->migrate())===1,'Foundation package not installed');
    $service=new TenantNumberRangeBootstrap($pdo);$plan=$service->inspect();
    numberBootstrapAssert($plan['can_apply']&&$plan['summary']['missing']===3&&!$plan['primary']['conflict'],'Initial numbering plan is wrong');
    numberBootstrapAssert($plan['ranges']['offers']['proposed']===['prefix'=>'WEL','format'=>'{prefix}{yy}-{number:5}','next_value'=>585],'Issuer prefix was not preserved');
    numberBootstrapAssert($plan['ranges']['customers']['proposed']===['prefix'=>'K','format'=>'{prefix}{number:5}','next_value'=>15726],'Customer source was not converted');
    numberBootstrapAssert($plan['ranges']['cooperations']['proposed']===['prefix'=>'KV','format'=>'{prefix}{yy}-{number:5}','next_value'=>3],'Cooperation prefix was not derived');
    $result=$service->apply();numberBootstrapAssert($result['inserted']===['primary'=>1,'number_ranges'=>3,'total'=>4],'Unexpected numbering inserts');
    numberBootstrapAssert($result['after']['summary']['missing']===0&&$result['after']['summary']['conflicts']===0,'Numbering verification failed');
    numberBootstrapAssert($service->apply()['inserted']['total']===0,'Idempotent numbering rerun inserted rows');
    numberBootstrapAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_workspace_releases WHERE is_ready=1')->fetchColumn()===0,'Workspace activated');
    $pdo->exec("UPDATE tenant_number_ranges SET prefix='BROKEN' WHERE tenant_id=$w AND kind='offers'");
    numberBootstrapAssert(!$service->inspect()['can_apply'],'Existing numbering conflict was accepted');
    try{$service->apply();throw new RuntimeException('Existing numbering conflict was overwritten');}catch(DomainException){}
    numberBootstrapAssert($pdo->query("SELECT prefix FROM tenant_number_ranges WHERE tenant_id=$w AND kind='offers'")->fetchColumn()==='BROKEN','Conflict changed');
    echo "Tenant number range bootstrap: primary tenant, issuer prefix conversion, all counters, idempotency and conflict stop passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
