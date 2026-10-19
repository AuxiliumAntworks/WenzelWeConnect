<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Database/MigrationRunner.php';
$checks=[];$check=static function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid;
$check(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'bounded synthetic runtime path');
$check(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','marked local synthetic instance');
$user=posix_getpwuid($uid)['name'];$connect=static fn()=>new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo=$connect();$server=$pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
$check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF'&&str_starts_with($server['version'],'10.11.'),'socket only isolated MariaDB');
$db='weconnect_document_ownership_schema_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');$pdo->exec('USE `'.$db.'`');
$sql=App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/456_customer_document_tenant_ownership.sql'));
$apply=static function(PDO $p)use($sql):void{foreach($sql as $q)$p->exec($q);};
try {
 $pdo->exec('CREATE TABLE customer_documents(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,offer_id INT UNSIGNED NULL,body_html LONGTEXT,public_token VARCHAR(64),status VARCHAR(30),created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO customer_documents(customer_id,body_html,public_token,status,created_at,updated_at) VALUES(7,'<p>Historischer &amp; unveränderter Brief</p>',REPEAT('a',64),'released','2026-10-01 10:00:00','2026-10-02 11:00:00')");
 $before=$pdo->query('SELECT * FROM customer_documents')->fetchAll();$wait=(int)$pdo->query('SELECT @@SESSION.lock_wait_timeout')->fetchColumn();
 $apply($pdo);$after=$pdo->query('SELECT * FROM customer_documents')->fetchAll();$expected=$before;foreach($expected as &$row)$row['tenant_id']=null;unset($row);
 $check($after===$expected,'additive migration retains all existing values and assigns no tenant');
 $check((int)$pdo->query('SELECT @@SESSION.lock_wait_timeout')->fetchColumn()===$wait,'session metadata lock wait restored after success');
 $column=$pdo->query("SHOW COLUMNS FROM customer_documents LIKE 'tenant_id'")->fetch();$check($column['Null']==='YES'&&$column['Default']===null&&$column['Type']==='int(10) unsigned','nullable unsigned tenant column without implicit default');
 $indexes=$pdo->query("SHOW INDEX FROM customer_documents WHERE Key_name='idx_customer_documents_tenant_customer'")->fetchAll();$check(array_column($indexes,'Column_name')===['tenant_id','customer_id','id'],'tenant customer identity lookup index');
 $pdo->exec("INSERT INTO customer_documents(customer_id,body_html,status) VALUES(8,'Open old upload','draft')");$check($pdo->query('SELECT tenant_id FROM customer_documents WHERE id=2')->fetchColumn()===null,'legacy insert remains compatible and unassigned');
 $pdo->exec('UPDATE customer_documents SET tenant_id=2 WHERE id=1');$before=$pdo->query('SELECT * FROM customer_documents ORDER BY id')->fetchAll();$apply($pdo);$check($pdo->query('SELECT * FROM customer_documents ORDER BY id')->fetchAll()===$before,'repeat migration preserves existing ownership and NULL records');
 $pdo->exec('ALTER TABLE customer_documents DROP INDEX idx_customer_documents_tenant_customer');$apply($pdo);$check(count($pdo->query("SHOW INDEX FROM customer_documents WHERE Key_name='idx_customer_documents_tenant_customer'")->fetchAll())===3,'partial schema installation resumes without changing rows');
 // A real concurrent legacy transaction must not be killed or silently waited on indefinitely.
 $pdo->exec('ALTER TABLE customer_documents DROP INDEX idx_customer_documents_tenant_customer');$pdo->beginTransaction();$pdo->query('SELECT * FROM customer_documents')->fetchAll();
 $other=$connect();$other->exec('USE `'.$db.'`');$started=microtime(true);$blocked=false;
 try{$apply($other);}catch(PDOException $e){$blocked=($e->errorInfo[1]??null)===1205;}
 $elapsed=microtime(true)-$started;
 $check($blocked&&$elapsed<9&&$pdo->inTransaction(),'busy metadata lock aborts within bounded wait and preserves running transaction');
 $pdo->rollBack();$apply($other);$check($other->query('SELECT * FROM customer_documents ORDER BY id')->fetchAll()===$before,'retry after old transaction ends retains every row');
 echo json_encode(['count'=>count($checks),'passed'=>$checks,'metadata_lock_timeout_seconds'=>round($elapsed,2),'synthetic_only'=>true,'production_applied'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
