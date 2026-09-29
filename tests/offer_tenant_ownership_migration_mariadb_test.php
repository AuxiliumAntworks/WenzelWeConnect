<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Database/MigrationRunner.php';

use App\Database\MigrationRunner;

function offerOwnershipAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-mariadb-'.$uid;
offerOwnershipAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
offerOwnershipAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker missing');
$user=posix_getpwuid($uid)['name'];
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
offerOwnershipAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$database='weconnect_offer_ownership_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try{
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE app_tenants(
        id INT UNSIGNED NOT NULL PRIMARY KEY,code VARCHAR(32) NOT NULL UNIQUE,name VARCHAR(190) NOT NULL
    ) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel'),(2,'globalmind','GlobalMind')");
    $pdo->exec('CREATE TABLE customers(id INT UNSIGNED NOT NULL PRIMARY KEY,name VARCHAR(190) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO customers VALUES(7,'Gemeinsames Unternehmen')");
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED NOT NULL PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,title VARCHAR(190) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offers VALUES(101,7,'Bestand A'),(102,7,'Bestand B')");
    $pdo->exec('CREATE TABLE offer_freight_matrices(
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,tenant_id INT NULL,offer_id INT NOT NULL,name VARCHAR(190) NOT NULL
    ) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offer_freight_matrices(tenant_id,offer_id,name) VALUES(NULL,101,'Matrix A'),(NULL,102,'Matrix B')");

    $migration=file_get_contents(__DIR__.'/../_database/migrations/355_offer_tenant_ownership.sql');
    offerOwnershipAssert($migration!==false,'Ownership migration missing');
    foreach(MigrationRunner::splitStatements($migration) as $statement){$pdo->exec($statement);}
    foreach(MigrationRunner::splitStatements($migration) as $statement){$pdo->exec($statement);}

    offerOwnershipAssert((int)$pdo->query('SELECT COUNT(*) FROM offers WHERE tenant_id=1')->fetchColumn()===2,'Existing offers were not assigned to Wenzel');
    offerOwnershipAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrices WHERE tenant_id=1')->fetchColumn()===2,'Freight matrices do not follow their offer tenant');
    offerOwnershipAssert((int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='tenant_id'")->fetchColumn()===0,'Shared companies were made tenant-owned');
    offerOwnershipAssert((int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN('offers','offer_freight_matrices') AND COLUMN_NAME='tenant_id' AND IS_NULLABLE='NO' AND COLUMN_TYPE LIKE '%unsigned%'")->fetchColumn()===2,'Tenant ownership columns are not mandatory unsigned values');
    offerOwnershipAssert((int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN('fk_offers_tenant','fk_offer_freight_matrices_tenant_offer') AND CONSTRAINT_TYPE='FOREIGN KEY'")->fetchColumn()===2,'Ownership foreign keys missing');

    $pdo->exec("INSERT INTO offers(id,tenant_id,customer_id,title) VALUES(103,2,7,'GlobalMind Angebot')");
    $pdo->exec("INSERT INTO offer_freight_matrices(tenant_id,offer_id,name) VALUES(2,103,'GlobalMind Matrix')");
    offerOwnershipAssert((int)$pdo->query('SELECT COUNT(DISTINCT customer_id) FROM offers WHERE tenant_id IN(1,2)')->fetchColumn()===1,'Shared company cannot be used by both tenants');
    try{$pdo->exec("INSERT INTO offer_freight_matrices(tenant_id,offer_id,name) VALUES(2,101,'Fremde Matrix')");throw new RuntimeException('Cross-tenant matrix accepted');}
    catch(PDOException){}
    try{$pdo->exec("INSERT INTO offers(id,tenant_id,customer_id,title) VALUES(104,NULL,7,'Ohne Mandant')");throw new RuntimeException('Offer without tenant accepted');}
    catch(PDOException){}
    echo "Offer tenant ownership migration: Wenzel backfill, shared companies, strict ownership, foreign keys and idempotence passed.\n";
}finally{
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
