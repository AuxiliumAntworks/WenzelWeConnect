<?php
declare(strict_types=1);
// Reuse only synthetic fixtures; never load .env, application bootstrap or production credentials.
require __DIR__.'/tenant_offer_pdf_contact_group_parity_test.php';
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid;
contactRoleAssert(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Invalid synthetic runtime');
contactRoleAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Unsafe local runtime');
contactRoleAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker missing');
$user=posix_getpwuid($uid)['name'];$dsn='mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
$db=new PDO($dsn,$user,'',$options);$writer=new PDO($dsn,$user,'',$options);
$server=$db->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
contactRoleAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF'&&str_starts_with($server['version'],'10.11.'),'Not our isolated MariaDB');
$name='weconnect_contact_capture_test_'.bin2hex(random_bytes(6));$db->exec('CREATE DATABASE `'.$name.'`');
try{
 $db->exec('USE `'.$name.'`');$writer->exec('USE `'.$name.'`');
 // Transfer fixture values/types, not translated application queries: all service SQL runs natively below.
 foreach($contactPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $table){
  contactRoleAssert(preg_match('/^[a-z_]+$/D',$table)===1,'Invalid fixture table');$columns=[];
  foreach($contactPdo->query('PRAGMA table_info('.$table.')') as $column){
   $type=strtoupper($column['type']);$sqlType=str_contains($type,'INT')?'BIGINT':(str_contains($type,'REAL')?'DOUBLE':'LONGTEXT');
   $columns[]='`'.$column['name'].'` '.$sqlType;
  }
  $db->exec('CREATE TABLE `'.$table.'` ('.implode(',',$columns).') ENGINE=InnoDB');
  foreach($contactPdo->query('SELECT * FROM `'.$table.'`') as $row){
   $q=$db->prepare('INSERT INTO `'.$table.'` VALUES('.implode(',',array_fill(0,count($row),'?')).')');$q->execute(array_values($row));
  }
 }
 $db->exec('INSERT INTO tenant_internal_contacts VALUES(7,6)');
 $guard=new class extends PDO{public int $calls=0;public function __construct(){}
  public function query(string $q,?int $mode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Unexpected global connection: '.$q);}
  public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Unexpected global connection: '.$q);}};
 (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
 $adapter=new App\Tenancy\TenantOfferPdfContactPresentation();
 $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$db->beginTransaction();
 $first=$adapter->capture($db,$test);
 $writer->exec("UPDATE wenzel_contacts SET email='parallel@example.test' WHERE id=6");
 contactRoleAssert($adapter->capture($db,$test)===$first,'Concurrent contact update entered the read snapshot');
 contactRoleAssert($guard->calls===0,'Capture used a global connection');
 $db->commit();
 $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$db->beginTransaction();
 contactRoleAssert($adapter->capture($db,$test)!==$first,'Fresh transaction missed contact drift');$db->rollBack();
 $writer->exec('DELETE FROM tenant_internal_contacts WHERE contact_id=4');
 $db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
 try{$adapter->capture($db,$test);throw new RuntimeException('Foreign derived area leader accepted');}catch(DomainException){}finally{$db->rollBack();}
 $writer->exec('INSERT INTO tenant_internal_contacts VALUES(7,4)');$writer->exec('DELETE FROM tenant_internal_contacts WHERE contact_id=6');
 $db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
 try{$adapter->capture($db,$test);throw new RuntimeException('Foreign department mailbox accepted');}catch(DomainException){}finally{$db->rollBack();}
 echo 'PASS MariaDB 10.11: read-only native contact capture; two-connection snapshot isolation; no global PDO; derived leader and mailbox tenant boundaries.'.PHP_EOL;
}finally{if($db->inTransaction())$db->rollBack();$db->exec('DROP DATABASE `'.$name.'`');}
