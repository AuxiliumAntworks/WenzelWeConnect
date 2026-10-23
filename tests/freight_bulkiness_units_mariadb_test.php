<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\FreightBulkinessUnitCatalog as Catalog;
use App\Services\OfferFreightBulkinessService as Bulk;
function ensure(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function denied(callable $call, int $code): void { try { $call(); throw new RuntimeException('Unexpected success'); } catch (DomainException $e) { ensure($e->getCode()===$code, $e->getMessage()); } }
$uid=posix_geteuid();
$runtime=getenv('BULKINESS_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid.'-bulkinessunits';
ensure(!is_link($runtime) && fileowner($runtime)===$uid && trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Synthetic instance required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
ensure(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Isolated socket only server required');
$db='test_bulkiness_units_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(30)); CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(60),name VARCHAR(60)); CREATE TABLE user_roles(user_id INT,role_id INT); CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(60)); CREATE TABLE role_permissions(role_id INT,permission_id INT)");
 $pdo->exec("CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value LONGTEXT,setting_type VARCHAR(20),label VARCHAR(190),description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME); CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(190),entity_type VARCHAR(190),entity_id VARCHAR(190),new_data LONGTEXT,created_at DATETIME)");
 $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'blocked'),(4,'active'); INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor'); INSERT INTO user_roles VALUES(1,1),(2,2),(3,1); INSERT INTO permissions VALUES(1,'offers.tariffs'); INSERT INTO role_permissions VALUES(2,1)");
 $defaults=Catalog::current($pdo);ensure($defaults===Catalog::defaults(),'Default units changed');
 $save=static fn(int $actor, string $id, mixed $name, ?string $rev=null, ?int $role=null)=>Catalog::save($pdo,$actor,$role,$id,$name,$rev??Catalog::revision(Catalog::current($pdo)));
 $save(1,'','Palette');
 $created=Catalog::current($pdo);$key=array_key_last($created);
 ensure(Catalog::choices($created)===['ldm','cbm','Palette'],'Create/reload failed');
 $json=json_encode(Bulk::normalize([['kg'=>'250,50','unit'=>'Palette']],Catalog::accepted($created)),JSON_THROW_ON_ERROR);
 $save(2,$key,'Europalette');
 ensure(Bulk::lines($json)===['250,5 kg je Palette'],'Renaming reinterpreted historical offer');
 $renamed=Catalog::current($pdo);
 ensure(in_array('Palette',Catalog::accepted($renamed),true) && !in_array('Palette',Catalog::choices($renamed),true),'Open form compatibility');
 ensure(Bulk::normalize([['kg'=>'12','unit'=>'Palette']],Catalog::accepted($renamed))[0]['unit']==='Palette','Open old selection lost');
 $save(1,'ldm','Lademeter');ensure(Bulk::lines('[{"kg":"1750","unit":"ldm"}]')===['1.750 kg je ldm'],'Original unit history lost');
 denied(fn()=>$save(1,'','CBM'),422);
 foreach(['',[],str_repeat('x',31),"\n",'<b>cbm</b>'] as $bad) denied(fn()=>$save(1,'',$bad),422);
 denied(fn()=>$save(1,'','Neu',Catalog::revision($defaults)),409);
 denied(fn()=>$save(1,'missing','Name'),409);
 foreach([3,4] as $actor) {denied(fn()=>Catalog::authorize($pdo,$actor,null),403);denied(fn()=>$save($actor,'','Forbidden'),403);}
 denied(fn()=>$save(1,'','Forbidden',null,99),403);
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');denied(fn()=>$save(1,'','Forbidden'),403);
 $pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 $pdo->exec('DELETE FROM role_permissions WHERE role_id=2');denied(fn()=>$save(2,'','Forbidden'),403);
 $before=Catalog::current($pdo);$audit=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
 $save(1,$key,'Europalette');ensure((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===$audit,'No-op audit');
 $pdo->exec("CREATE TRIGGER reject_unit_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic rejection'");
 try {$save(1,'','Rollback');throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
 ensure(Catalog::current($pdo)===$before,'Partial catalog write after failed audit');
 $pdo->exec('DROP TRIGGER reject_unit_audit');
 $q=$pdo->prepare('EXPLAIN SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');$q->execute([Catalog::KEY]);$plan=$q->fetch();ensure($plan['key']==='PRIMARY' && (int)$plan['rows']===1,'Unbounded settings read');
 $full=Catalog::current($pdo);
 while(count($full)<Catalog::LIMIT) {$n=count($full);$full['unit_'.str_pad(dechex($n),24,'0',STR_PAD_LEFT)]=['name'=>'Synthetische Einheit '.$n,'previous'=>[]];}
 $pdo->prepare('UPDATE offer_settings SET setting_value=? WHERE setting_key=?')->execute([json_encode($full),Catalog::KEY]);
 denied(fn()=>$save(1,'','Einheit 101'),422);
 $hundred=array_map(static fn(string $unit):array=>['kg'=>'100','unit'=>$unit],Catalog::choices($full));
 ensure(count(Bulk::normalize($hundred,Catalog::accepted($full)))===100,'Maximum catalog/row count failed');
 $start=hrtime(true);for($i=0;$i<100;$i++) Catalog::current($pdo);$elapsed=(hrtime(true)-$start)/1e6;
 echo json_encode(['checks'=>'create/edit/reload, global sysadmin, normal tariff editor, blocked/revoked actors, role view, duplicates, stale revision, atomic audit rollback, old open forms, immutable historical unit wording','catalog_units'=>count($full),'catalog_read_plan'=>$plan['type'],'catalog_rows'=>$plan['rows'],'100_reads_ms'=>round($elapsed,2),'peak_bytes'=>memory_get_peak_usage(true)],JSON_PRETTY_PRINT)."\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
