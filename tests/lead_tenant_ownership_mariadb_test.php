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

$database='weconnect_lead_ownership_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(40) NOT NULL UNIQUE)");
    $pdo->exec("INSERT INTO app_tenants VALUES(47,'wenzel'),(93,'globalmind')");
    $pdo->exec("CREATE TABLE leads(id BIGINT UNSIGNED PRIMARY KEY,customer_id INT,subject TEXT,status_code VARCHAR(40),deleted_at DATETIME,updated_at DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offers(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NULL)");
    $pdo->exec("INSERT INTO offers VALUES(1,93),(2,NULL)");
    $pdo->exec("INSERT INTO leads(id,customer_id,subject,status_code,deleted_at,updated_at) VALUES(1,1,'Unchanged','open',NULL,'2020-01-01'),(2,999,'Missing shared customer','completed','2021-01-01','2020-02-02'),(3,1,'Previously assigned','open',NULL,'2020-03-03'),(4,1,'Concurrent edit','planned',NULL,'2020-04-04')");
    repairAssert(\App\Tenancy\LeadCreationTenant::parts($pdo,'outlook')===['column'=>'','value'=>''],'Old schema compatibility failed');
    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/386_lead_tenant_ownership.sql');
    foreach([1,2] as $run)foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
    $pdo->exec('UPDATE leads SET tenant_id=93,updated_at=updated_at WHERE id=3');
    $ownership=new LeadTenantOwnership($pdo);
    repairAssert(\App\Tenancy\LeadCreationTenant::parts($pdo,'outlook')['value']===',47','Outlook import not assigned to Wenzel');
    repairAssert(\App\Tenancy\LeadCreationTenant::parts($pdo,'manual')['value']===',47','Legacy manual assignment changed');
    repairAssert(\App\Tenancy\LeadCreationTenant::parts($pdo,'offer',1)['value']===',93','Offer tenant not inherited');
    repairAssert(\App\Tenancy\LeadCreationTenant::parts($pdo,'lead',3)['value']===',93','Parent tenant not inherited');
    repairAssert(\App\Tenancy\LeadCreationTenant::parts($pdo,'lead',1)['value']===',47','Transitional Wenzel follow-up unavailable');
    $_ENV['TENANT_LEAD_WORKFLOWS']='1';
    foreach([['lead',1],['offer',2],['lead',999]] as [$origin,$id]) {
        $denied=false;try {\App\Tenancy\LeadCreationTenant::parts($pdo,$origin,$id);}catch(RuntimeException){$denied=true;}
        repairAssert($denied,'Active path accepted unassigned/missing origin');
    }
    $pdo->exec('CREATE TABLE tenant_lead_microsoft_bindings(id INT PRIMARY KEY,is_enabled TINYINT)');
    try {\App\Tenancy\LeadCreationTenant::parts($pdo,'outlook');throw new RuntimeException('Active Outlook import accepted missing explicit binding');}catch(DomainException){}
    unset($_ENV['TENANT_LEAD_WORKFLOWS']);
    repairAssert($ownership->legacyTenant()===47,'Tenant ID must resolve by stable code, not fixed ID');
    repairAssert($ownership->inventory(4)['unassigned']===3,'Inventory mutated or missed rows');
    $before=$pdo->query('SELECT * FROM leads ORDER BY id')->fetchAll();
    $first=$ownership->backfill(4,1);
    repairAssert($first['assigned']===1&&$first['last_id']===1,'Batch bound ignored');
    // An ordinary connection commits an edit and a new lead between migration batches.
    $other=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $other->exec("UPDATE leads SET subject='Saved while migration runs',status_code='completed' WHERE id=4");
    $edited=$pdo->query('SELECT * FROM leads WHERE id=4')->fetch();
    $other->exec("INSERT INTO leads(id,subject,status_code) VALUES(5,'After captured boundary','open')");
    repairAssert($ownership->backfill(4,1)['last_id']===2,'Deleted/orphaned legacy lead omitted');
    repairAssert($ownership->backfill(4,1)['last_id']===4,'Resume missed legacy row');
    repairAssert($ownership->backfill(4,1)['assigned']===0,'Repeat changed assigned rows');
    $after=$pdo->query('SELECT * FROM leads WHERE id<=4 ORDER BY id')->fetchAll();
    foreach($after as $i=>$row) {
        $expected=$row['id']===4?$edited:$before[$i];
        $expected['tenant_id']=$row['id']===3?93:47;
        repairAssert($row===$expected,'Migration changed business data/timestamp for '.$row['id']);
    }
    repairAssert($pdo->query('SELECT tenant_id FROM leads WHERE id=5')->fetchColumn()===null,'Captured boundary ignored');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_lead_ownership_audit')->fetchColumn()===3,'Audit mismatch');
    repairAssert($ownership->fromLead(3)===93&&$ownership->fromOffer(1)===93,'Origin tenant was replaced with workspace/customer');
    foreach([fn()=>$ownership->fromLead(5),fn()=>$ownership->fromLead(999),fn()=>$ownership->fromOffer(2),fn()=>$ownership->fromOffer(0)] as $call) {
        try {$call();throw new RuntimeException('Unassigned/missing origin accepted');}catch(DomainException){}
    }
    $pdo->exec("INSERT INTO tenant_lead_ownership_audit(lead_id,tenant_id,origin) VALUES(5,47,'conflicting_audit')");
    try {$ownership->backfill(5);throw new RuntimeException('Audit failure was ignored');}catch(PDOException){}
    repairAssert($pdo->query('SELECT tenant_id FROM leads WHERE id=5')->fetchColumn()===null,'Audit failure did not roll back assignment');
    $pdo->exec('DELETE FROM tenant_lead_ownership_audit WHERE lead_id=5');
    repairAssert($ownership->backfill(5)['assigned']===1,'Late Wenzel batch failed');
    repairAssert($ownership->inventory(5)===['through_id'=>5,'tenant_id'=>47,'total'=>5,'unassigned'=>0,'wenzel'=>4,'other_tenants'=>1],'Final inventory mismatch');
    echo "Lead ownership: repeatable online schema, bounded backfill, concurrent edits, timestamps, deleted/orphaned records, explicit origins and audit rollback passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
