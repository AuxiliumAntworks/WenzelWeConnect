<?php declare(strict_types=1);
// Exact migration against a disposable database on the socket-only synthetic instance.
require dirname(__DIR__).'/vendor/autoload.php';
use App\Database\MigrationRunner;
use App\Services\ContactDepartmentService;
use App\Services\OfferContactSchemaService;
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime)!==$uid || trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') throw new RuntimeException('Synthetic local instance required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if(realpath($server['datadir'])!==realpath($runtime.'/data') || (int)$server['socket_only']!==1 || $server['events']!=='OFF') throw new RuntimeException('Wrong local server');
$db='test_contact_departments_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec('CREATE TABLE wenzel_contact_departments(id INT UNSIGNED PRIMARY KEY,name VARCHAR(80),is_active TINYINT,sort_order INT)');
 $pdo->exec('CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY,department_id INT UNSIGNED NULL)');
 $pdo->exec('CREATE TABLE offer_contact_assignments(offer_id INT,contact_id INT UNSIGNED,assignment_role VARCHAR(30))');
 $pdo->exec('CREATE TABLE wenzel_contact_area_roles(id INT PRIMARY KEY)');
 $pdo->exec("INSERT INTO wenzel_contact_departments VALUES(10,'A',1,10),(11,'B',1,20)");
 $pdo->exec('INSERT INTO wenzel_contacts VALUES(1,10),(2,11),(3,NULL)');
 $pdo->exec("INSERT INTO offer_contact_assignments VALUES(1,1,'processor'),(1,2,'dispatcher'),(1,2,'sales'),(2,3,'dispatcher')");
 $statements=MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/352_contact_department_roles.sql'));
 foreach($statements as $sql)$pdo->exec($sql);
 $values=$pdo->query('SELECT assignment_role,department_id FROM offer_contact_assignments WHERE offer_id=1')->fetchAll(PDO::FETCH_KEY_PAIR);
 if($values!==['processor'=>10,'dispatcher'=>11,'sales'=>null])throw new RuntimeException('Backfill changed wrong roles');
 if((int)$pdo->query('SELECT department_id FROM offer_contact_assignments WHERE offer_id=2')->fetchColumn()!==0)throw new RuntimeException('Empty existing department not frozen');
 $pdo->exec('UPDATE wenzel_contacts SET department_id=11 WHERE id=1');
 foreach($statements as $sql)$pdo->exec($sql);
 if((int)$pdo->query("SELECT department_id FROM offer_contact_assignments WHERE assignment_role='processor'")->fetchColumn()!==10)throw new RuntimeException('Repeated migration changed saved department');
 $data=ContactDepartmentService::validate($pdo,['contact_departments_present'=>1,'contact_departments'=>['processor'=>[10,11]]]);
 $pdo->beginTransaction();ContactDepartmentService::save($pdo,1,$data);OfferContactSchemaService::ensureAreaRoles($pdo);
 if(!$pdo->inTransaction())throw new RuntimeException('Role schema implicitly committed contact save');
 $pdo->rollBack();
 if((int)$pdo->query('SELECT COUNT(*) FROM wenzel_contact_department_roles')->fetchColumn()!==0)throw new RuntimeException('Contact rollback failed');
 ContactDepartmentService::save($pdo,1,$data);
 $pdo->exec('DELETE FROM wenzel_contacts WHERE id=1');
 if((int)$pdo->query('SELECT COUNT(*) FROM wenzel_contact_department_roles')->fetchColumn()!==0)throw new RuntimeException('FK cleanup failed');
 echo "MariaDB: exact migration, repeated backfill, role isolation, FK cleanup and transaction preservation passed\n";
} finally {
 if($pdo->inTransaction())$pdo->rollBack();
 $pdo->exec('DROP DATABASE `'.$db.'`');
}
