<?php
declare(strict_types=1);
namespace App\Core {
 // Prevent the legacy static audit bridge from creating any secondary connection.
 final class Audit { public static array $events=[]; public static function log(...$args):void{self::$events[]=$args;} }
}
namespace {
 spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';}});
 function stateAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
 $uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
 stateAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Unsafe local runtime');
 stateAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local marker missing');
 $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 $server=$pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
 stateAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF'&&str_starts_with($server['version'],'10.11.'),'Not the isolated local MariaDB');
 $database='weconnect_offer_existing_states_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
 $_ENV['TENANT_OFFER_READS']='0';
 try{
  $pdo->exec('USE `'.$database.'`');
  $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,status VARCHAR(40),created_at DATETIME,updated_at DATETIME,updated_by INT,sent_at DATETIME) ENGINE=InnoDB');
  $pdo->exec("INSERT INTO offers VALUES(1,'draft',NOW(),NOW(),1,NULL)");
  $pdo->exec("CREATE TABLE wenzel_contacts(id INT PRIMARY KEY,is_active TINYINT,email VARCHAR(254)); INSERT INTO wenzel_contacts VALUES(11,1,'review@example.invalid')");
  $mail=[];$archive=[];
  $legacy=new App\Services\OfferApprovalActionService(
   archive:static function(...$args)use(&$archive):void{$archive[]=$args[2];},
   requestMail:static function(...$args)use(&$mail):array{$mail[]='requested';return ['ok'=>true];},
   grantedMail:static function(...$args)use(&$mail):array{$mail[]='granted';return ['ok'=>true];}
  );
  $actor=['id'=>1,'wenzel_contact_id'=>11,'email'=>'review@example.invalid'];
  App\Services\OfferApprovalSchemaService::ensure($pdo);
  $matrix=require __DIR__.'/support/tenant_offer_approval_status_matrix.php';$requests=0;$decisions=0;
  foreach($matrix as $status=>[$requestedStatus,$rejectedStatus]){
   foreach(['not_requested','requested','approved','rejected'] as $prior){
    $pdo->prepare("UPDATE offers SET status=?,approval_status=?,sent_at='2026-01-02 12:00:00' WHERE id=1")->execute([$status,$prior]);
    $result=$legacy->execute($pdo,1,'request',['approver_contact_ids'=>[11],'approval_mode'=>'all'],$actor,false);
    $saved=$pdo->query('SELECT status,approval_status,sent_at FROM offers WHERE id=1')->fetch();
    stateAssert($result['outcome']==='requested'&&$saved['status']===$requestedStatus&&$saved['approval_status']==='requested'&&$saved['sent_at']==='2026-01-02 12:00:00','Existing request semantics changed: '.$status.'/'.$prior);$requests++;
   }
   foreach(['approve','reject'] as $action){
    $legacy->execute($pdo,1,'request',['approver_contact_ids'=>[11]],$actor,false);
    // Existing decisions require an open approval, not an approval_pending offer status.
    $pdo->prepare('UPDATE offers SET status=? WHERE id=1')->execute([$status]);
    $result=$legacy->execute($pdo,1,$action,[],$actor,false);$saved=$pdo->query('SELECT status,approval_status,sent_at FROM offers WHERE id=1')->fetch();
    $expected=$action==='approve'?'approved':($status==='approval_pending'?'review':$status);
    stateAssert($result['outcome']===($action==='approve'?'approved':'rejected')&&$saved['status']===$expected&&$saved['sent_at']==='2026-01-02 12:00:00','Existing decision semantics changed: '.$status.'/'.$action);$decisions++;
   }
  }
  stateAssert(count($mail)===$requests+count($matrix)*3&&count($archive)===count($matrix),'Unexpected existing side effects');
  echo "Existing approval service: $requests requests and $decisions decisions across 15 states, re-request and delivery timestamp retention passed; archive/mail intercepted.\n";
 }finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
}
