<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\CustomerTypeService as Types;
function typeCheck(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); }
$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-mariadb-'.$uid;
typeCheck(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Unsafe local runtime');
typeCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Wrong local instance');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
typeCheck(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Not isolated synthetic MariaDB');
$database='weconnect_customer_types_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'`');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(255))');
    $pdo->exec("INSERT INTO customers VALUES(1,'Synthetic legacy customer')");
    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/363_customer_types.sql');
    $pdo->exec($migration);
    Types::requireSchema($pdo);
    typeCheck(Types::options(null,$pdo)===Types::TYPES,'Migration seeds defaults');
    typeCheck($pdo->query('SELECT customer_type_code FROM customers WHERE id=1')->fetchColumn()===null,'Legacy customer not classified without evidence');
    Types::save($pdo,['code'=>'association','name'=>'Verein / Verband','sort_order'=>'2','is_active'=>'0']);
    $custom=Types::save($pdo,['name'=>'Öffentliche Einrichtung','sort_order'=>'5','is_active'=>'1']);
    $pdo->prepare('UPDATE customers SET customer_type_code=? WHERE id=1')->execute([Types::assignment($custom,null,$pdo)]);
    $pdo->exec($migration);
    Types::rows($pdo,true);
    typeCheck(Types::label('association',$pdo)==='Verein / Verband','Rerun preserves renamed catalog');
    typeCheck(!isset(Types::options(null,$pdo)['association']),'Rerun preserves inactive catalog');
    typeCheck($pdo->query('SELECT customer_type_code FROM customers WHERE id=1')->fetchColumn()===$custom,'Rerun preserves assignment');
    typeCheck(count(Types::rows($pdo))===4,'Rerun does not duplicate catalog');
    $pdo->exec("INSERT INTO customers(id,name,customer_type_code) VALUES
        (2,'Bestand ohne Kundenart',NULL),
        (3,'Bestand mit leerer Kundenart',''),
        (4,'Bereits als Verein eingeordnet','association'),
        (5,'Bereits als Privatperson eingeordnet','private_person'),
        (6,'Bereits als Unternehmen eingeordnet','company'),
        (7,'Bestand mit Leerzeichen','  ')");
    $backfill=file_get_contents(dirname(__DIR__).'/_database/migrations/364_customer_types_existing_companies.sql');
    $pdo->exec($backfill);
    $assignments=$pdo->query('SELECT id,customer_type_code FROM customers ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    typeCheck($assignments===[1=>$custom,2=>'company',3=>'company',4=>'association',5=>'private_person',6=>'company',7=>'company'],'Backfill classifies unassigned existing customers and preserves explicit assignments');
    $pdo->exec($backfill);
    typeCheck($pdo->query('SELECT id,customer_type_code FROM customers ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR)===$assignments,'Repeated backfill preserves customer types');
    $pdo->exec("INSERT INTO customers(id,name) VALUES(8,'Später angelegter Kunde')");
    typeCheck($pdo->query('SELECT customer_type_code FROM customers WHERE id=8')->fetchColumn()===null,'Backfill does not impose a default on future customers');
    echo "Customer types MariaDB: migration, defaults, catalog maintenance, existing customer backfill and repeat deployment passed.\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
