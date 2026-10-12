<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if(str_starts_with($class,'App\\')){ $p=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($p))require $p; }
});
use App\Services\OfferDispatcherCloneService as Copy;
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
$assert(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Invalid synthetic runtime path');
$assert(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolated runtime required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
$assert(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Socket-only synthetic database required');
$db='weconnect_dispatcher_clone_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try{
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec('CREATE TABLE offers(id INT PRIMARY KEY) ENGINE=InnoDB');$pdo->exec('INSERT INTO offers VALUES(1),(2),(3)');
 $pdo->exec('CREATE TABLE wenzel_contacts(id INT PRIMARY KEY) ENGINE=InnoDB');$pdo->exec('INSERT INTO wenzel_contacts VALUES(11),(12)');
 $pdo->exec("CREATE TABLE offer_contact_assignments(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT NOT NULL,contact_id INT NOT NULL,assignment_role ENUM('dispatcher','sales','processor') NOT NULL,show_on_offer TINYINT DEFAULT 1,show_on_pdf TINYINT DEFAULT 1,sort_order INT DEFAULT 100,department_id INT NULL,created_at DATETIME NOT NULL,UNIQUE KEY uq_contact(offer_id,contact_id,assignment_role),FOREIGN KEY(offer_id) REFERENCES offers(id),FOREIGN KEY(contact_id) REFERENCES wenzel_contacts(id)) ENGINE=InnoDB");
 $pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_offer,show_on_pdf,sort_order,department_id,created_at) VALUES(1,11,'dispatcher',1,0,20,71,'2026-01-01'),(1,12,'dispatcher',0,1,10,NULL,'2026-01-01'),(1,11,'processor',1,1,30,90,'2026-01-01'),(3,11,'dispatcher',1,1,1,999,'2026-01-01')");
 $before=$pdo->query('SELECT * FROM offer_contact_assignments ORDER BY id')->fetchAll();
 try{Copy::copy($pdo,1,2);throw new RuntimeException('Missing transaction accepted');}catch(LogicException){}
 $pdo->beginTransaction();Copy::copy($pdo,1,2);$pdo->commit();
 $fields='contact_id,assignment_role,show_on_offer,show_on_pdf,sort_order,department_id';
 $source=$pdo->query("SELECT $fields FROM offer_contact_assignments WHERE offer_id=1 AND assignment_role='dispatcher' ORDER BY sort_order")->fetchAll();
 $target=$pdo->query("SELECT $fields FROM offer_contact_assignments WHERE offer_id=2 ORDER BY sort_order")->fetchAll();
 $assert($source===$target,'Native copied values differ');
 $assert($before===$pdo->query('SELECT * FROM offer_contact_assignments WHERE offer_id<>2 ORDER BY id')->fetchAll(),'Source or unrelated offer changed');
 $pdo->beginTransaction();
 try{Copy::copy($pdo,1,2);throw new RuntimeException('Duplicate destination silently overwritten');}catch(PDOException){}finally{$pdo->rollBack();}
 $assert($target===$pdo->query("SELECT $fields FROM offer_contact_assignments WHERE offer_id=2 ORDER BY sort_order")->fetchAll(),'Conflict changed target');
 $pdo->beginTransaction();$pdo->exec('INSERT INTO offers VALUES(4)');Copy::copy($pdo,2,4);$pdo->rollBack();
 $assert((int)$pdo->query('SELECT COUNT(*) FROM offers WHERE id=4')->fetchColumn()===0&&(int)$pdo->query('SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=4')->fetchColumn()===0,'Rollback left partial copy');
 $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$pdo->beginTransaction();
 try{Copy::copy($pdo,1,2);throw new RuntimeException('Tenant guard bypassed');}catch(DomainException $e){$assert($e->getMessage()===App\Tenancy\LegacyOfferAccess::MESSAGE,'Wrong tenant guard');}finally{$pdo->rollBack();unset($_ENV['APP_ENV'],$_ENV['TENANT_OFFER_READS']);}
 $pdo->exec('DROP TABLE offer_contact_assignments');
 $pdo->beginTransaction();Copy::copy($pdo,1,2);$pdo->commit();
 $pdo->exec('CREATE TABLE offer_contact_assignments(offer_id INT,contact_id INT,assignment_role VARCHAR(30)) ENGINE=InnoDB');$pdo->exec("INSERT INTO offer_contact_assignments VALUES(1,11,'dispatcher')");
 $pdo->beginTransaction();Copy::copy($pdo,1,2);$pdo->commit();
 $assert((int)$pdo->query('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=2')->fetchColumn()===11,'Older schema compatibility failed');
 echo "PASS: native MariaDB placeholders, saved values/department NULL, unchanged source, conflict/rollback, legacy boundary, missing table and older schema.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
