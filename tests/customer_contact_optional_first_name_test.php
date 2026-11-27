<?php
declare(strict_types=1);
// Real controller and SQL persistence; external authentication/sync adapters are isolated.
namespace App\Auth { final class Auth { static function requirePermission(string $p): void { $GLOBALS['permissions'][]=$p; if (!empty($GLOBALS['deny'])) { throw new \RuntimeException('denied'); } } } }
namespace App\Core {
 final class Database { static function pdo(): \PDO { return $GLOBALS['pdo']; } }
 final class DatabaseSchema { static function cachedColumns(\PDO $p,string $t,bool $fresh=false): array { return array_fill_keys(array_column($p->query('PRAGMA table_info('.$t.')')->fetchAll(\PDO::FETCH_ASSOC),'name'),true); } static function cachedTableExists(\PDO $p,string $t): bool { return true; } }
 final class Audit { static function log(...$args): void {} }
}
namespace App\Services {
 final class CustomerContactSchemaService { static function ensure(\PDO $p): void {} }
 final class CustomerMasterAudit { static function snapshot(...$a): ?array { return null; } static function created(...$a): void {} static function updated(...$a): void {} }
 final class CustomerProfileService { static function casNotes(mixed $s): string { return trim((string)$s); } }
 // Adresspool Paket 3: ohne Migration 532 keine Systemansprechpartner (Formular unverändert).
 final class CustomerSourceLinks { function __construct(\PDO $p) {} function ready(): bool { return false; } }
 final class CustomerContactAddressBookService { function syncAssignedUsers(int $id): array { $GLOBALS['synced'][]=$id; return ['skipped'=>0]; } function status(...$args): array { return []; } }
}
namespace App\Http\Controller {
 abstract class AbstractController {
 protected function redirect(string $url,int $status=302): never { $GLOBALS['redirect']=$url; finish(); }
 protected function render(string $view,array $data=[]): string { $GLOBALS['render']=$data; return ''; }
 }
 function finish(): never { echo json_encode(['redirect'=>$GLOBALS['redirect']??'', 'errors'=>$GLOBALS['render']['errors']??[], 'rows'=>$GLOBALS['pdo']->query('SELECT * FROM customer_contacts')->fetchAll(\PDO::FETCH_ASSOC), 'permissions'=>$GLOBALS['permissions']??[], 'csrf'=>$GLOBALS['csrf']??false, 'synced'=>$GLOBALS['synced']??[]]); exit; }
}
namespace App\Tenancy { final class CustomerTenantGuard { static function denied(string $a): ?string { return null; } static function require(string $a): void {} } }
namespace {
function require_login(): void {}
function current_user_id(): int { return 1; }
function csrf_check(): void { $GLOBALS['csrf']=true; if (($_POST['_csrf']??'')!=='test') throw new RuntimeException('csrf'); }
if (($argv[1]??'')==='case') {
 $GLOBALS['pdo']=$pdo=new \Pdo\Sqlite('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->createFunction('NOW',fn()=> '2026-10-19 12:00:00');
 $pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT); INSERT INTO customers VALUES(1,'Synthetic company','TEST')");
 $columns=['customer_id','salutation','title','first_name','last_name','position','department','email','phone','mobile','birthday','is_primary','is_offer_contact','is_invoice_contact','is_operations_contact','note','cas_notes','status','created_by','updated_by','created_at','updated_at'];
 $pdo->exec('CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY AUTOINCREMENT,'.implode(',',array_map(fn($c)=>$c.' TEXT',$columns)).')');
 $_SERVER['REQUEST_METHOD']='POST'; $_GET=[];
 $_POST=['customer_id'=>1,'salutation'=>'frau','first_name'=>'','last_name'=>'Muster','email'=>'contact@example.test','_csrf'=>'test'];
 if($argv[2]==='edit') { $pdo->exec("INSERT INTO customer_contacts(id,customer_id,salutation,first_name,last_name,email,note) VALUES(1,1,'frau','Original','Alt','old@example.test','bestehende Notiz')"); $_POST['id']=1; $_POST['note']='bestehende Notiz'; }
 $case=$argv[3];
 if($case==='whitespace') $_POST['first_name']='   ';
 elseif($case==='absent') unset($_POST['first_name']);
 elseif($case==='named') $_POST['first_name']=' Erika ';
 elseif($case==='customer') $_POST['customer_id']=999;
 elseif(in_array($case,['salutation','last_name','email'],true)) $_POST[$case]='';
 elseif($case==='invalid_email') $_POST['email']='invalid';
 elseif($case==='birthday') $_POST['birthday']='2026-02-30';
 elseif($case==='csrf') $_POST['_csrf']='wrong';
 elseif($case==='denied') $GLOBALS['deny']=true;
 // Zusatzfelder (Migration 521): echte Dienste, Niederlassungstabelle für die Auswahl.
 require_once __DIR__.'/../app/Services/ContactLanguageCatalog.php';
 require_once __DIR__.'/../app/Services/CustomerContactAdditionalFields.php';
 require_once __DIR__.'/../app/Services/CustomerContactFunctionMailbox.php';
 // Funktionspostfach (Migration 522): Spalten vorhanden; Anrede/Nachname leer, Bezeichnung Pflicht.
 if(in_array($case,['mailbox_ok','mailbox_nolabel'],true)){
  $pdo->exec('ALTER TABLE customer_contacts ADD COLUMN is_function_mailbox INTEGER NOT NULL DEFAULT 0');
  $pdo->exec('ALTER TABLE customer_contacts ADD COLUMN function_label TEXT');
  $_POST['salutation']='';$_POST['last_name']='';$_POST['first_name']='';$_POST['is_function_mailbox']='1';$_POST['function_label']=$case==='mailbox_ok'?' Rechnungen,  Mahnung ':'  ';
 }
 if($case==='mailbox_premigration'){$_POST['salutation']='';$_POST['last_name']='';$_POST['is_function_mailbox']='1';$_POST['function_label']='Rechnungen';}
 $pdo->exec("CREATE TABLE IF NOT EXISTS customer_addresses(id INTEGER PRIMARY KEY,customer_id INTEGER,address_type TEXT,label TEXT,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT)");
 require __DIR__.'/../app/Http/Controller/CustomerContactController.php';
 try { $controller=new App\Http\Controller\CustomerContactController(); $argv[2]==='create' ? $controller->createPage() : $controller->edit(); }
 catch(RuntimeException $e) { $GLOBALS['render']=['errors'=>[$e->getMessage()]]; }
 App\Http\Controller\finish();
}
$count=0;
foreach(['create','company','edit'] as $path) foreach(['empty','whitespace','absent','named','salutation','last_name','email','invalid_email','birthday','customer','csrf','denied','mailbox_ok','mailbox_nolabel','mailbox_premigration'] as $case) {
 $cmd=[PHP_BINARY,__FILE__,'case',$path,$case];$p=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
 $r=json_decode($out,true);if($exit!==0||!is_array($r))throw new RuntimeException($out.$err);
 $ok=in_array($case,['empty','whitespace','absent','named','mailbox_ok'],true);
 if(count($r['rows'])!==($ok||$path==='edit'?1:0))throw new RuntimeException("Unexpected persistence: $path/$case ".$out);
 if($case==='mailbox_ok' && ((int)$r['rows'][0]['is_function_mailbox']!==1 || $r['rows'][0]['function_label']!=='Rechnungen, Mahnung' || $r['rows'][0]['salutation']!=='' || $r['rows'][0]['last_name']!==''))throw new RuntimeException("Function mailbox not stored: $path ".$out);
 if($case==='mailbox_nolabel' && $path!=='create' && !in_array('Bitte eine Bezeichnung für das Funktionspostfach eintragen.',$r['errors'],true))throw new RuntimeException('Missing label error '.$out);
 if($case==='mailbox_nolabel' && $path==='create' && !str_contains($r['redirect'],'error=function_label'))throw new RuntimeException('Missing label redirect '.$out);
 if($case==='mailbox_premigration' && ($path==='create' ? !str_contains($r['redirect'],'error=required_fields') : !in_array('Anrede und Nachname sind Pflichtfelder.',$r['errors'],true)))throw new RuntimeException('Before migration a function mailbox must not bypass required fields '.$out);
 if($ok && ($r['rows'][0]['first_name']!==($case==='named'?'Erika':'') || !$r['csrf'] || !in_array('customers.edit',$r['permissions'],true) || $r['synced']!==[1] || !str_contains($r['redirect'],'saved=1')))throw new RuntimeException("Save contract failed: $path/$case ".$out);
 if($path==='edit' && !$ok && $r['rows'][0]['first_name']!=='Original')throw new RuntimeException('Invalid edit changed stored data');
 if($path==='edit' && $ok && $r['rows'][0]['note']!=='bestehende Notiz')throw new RuntimeException('Existing note lost');
 $count++;
}
echo "$count isolated controller/SQL cases passed\n";
}
