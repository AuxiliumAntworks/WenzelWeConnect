<?php
declare(strict_types=1);
// Isolated transport fixture: login/global permissions are test doubles;
// actual tenant authorization, live SysadminAccess, controller, router and writes run unchanged.
namespace App\Auth { final class Auth {
 public static function requireLogin():void{if(self::user()['id']<1){http_response_code(401);exit('Test login required');}}
 public static function requirePermission(string $p):void{if(($_SERVER['HTTP_X_TEST_GLOBAL_PERMISSION']??'allow')==='deny'){http_response_code(403);exit('Test global permission denied');}}
 public static function isViewAsActive():bool{return ($_SERVER['HTTP_X_TEST_VIEW_AS']??'0')==='1';}
 public static function isImpersonating():bool{return false;}
 public static function user():array{return ['id'=>(int)($_SERVER['HTTP_X_TEST_ACTOR']??1)];}
} }
namespace {
if(PHP_SAPI!=='cli' && (PHP_SAPI!=='cli-server' || !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true))){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $c)use($root):void{if(str_starts_with($c,'App\\'))require $root.'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
$runtime='/private/tmp/weconnect-numbering-mariadb-'.posix_geteuid();
if(is_link($runtime)||fileowner($runtime)!==posix_geteuid())throw new \RuntimeException('Unsafe instance owner');
if(trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new \RuntimeException('Not synthetic');
$pdo=new \PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();if(realpath($server['d'])!==realpath($runtime.'/data')||!$server['n']||$server['e']!=='OFF')throw new \RuntimeException('Unsafe instance');
$db=getenv('WECONNECT_NUMBERING_ROUTE_TEST_DB');
if(!is_string($db)||!preg_match('/^weconnect_numbering_route_[a-f0-9]{12}$/D',$db))throw new \RuntimeException('Unique synthetic database required');
if(PHP_SAPI==='cli'){
 if(($argv[1]??'')==='drop'){$pdo->exec('DROP DATABASE IF EXISTS '.$db);exit;}
 if(($argv[1]??'')!=='create'){
  $pdo->exec('USE '.$db);
  switch($argv[1]??''){
   case 'revoke':$pdo->exec('DELETE FROM user_roles WHERE user_id=1');break;
   case 'restore':$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,1)');break;
   case 'lock':$pdo->exec("UPDATE users SET status='locked' WHERE id=1");break;
   case 'unlock':$pdo->exec("UPDATE users SET status='active' WHERE id=1");break;
   case 'revoke-delegate':$pdo->exec("DELETE FROM tenant_operation_permissions WHERE user_id=2");break;
   case 'state':
    echo json_encode(['defaults'=>$pdo->query('SELECT tenant_id,values_json,revision FROM tenant_offer_numbering_defaults ORDER BY tenant_id')->fetchAll(),
      'ranges'=>$pdo->query('SELECT * FROM tenant_number_ranges ORDER BY tenant_id,kind')->fetchAll(),
      'legacy'=>$pdo->query('SELECT setting_key,setting_value FROM offer_settings ORDER BY setting_key')->fetchAll(),
      'audit'=>$pdo->query('SELECT tenant_id,area,actor_id FROM tenant_operation_audit ORDER BY id')->fetchAll()],JSON_THROW_ON_ERROR);break;
   default:throw new \RuntimeException('Unknown test control');
  }exit;
 }
 $pdo->exec('CREATE DATABASE '.$db);$pdo->exec('USE '.$db);require __DIR__.'/tenant_numbering_fixture.php';
 
 $pdo->exec("INSERT INTO users VALUES(5,'active');INSERT INTO tenant_operation_permissions VALUES(2,2,'numbering',1),(5,2,'numbering',0)");
 foreach(\App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/446_annual_number_sequences.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("ALTER TABLE wenzel_contacts ADD role_title VARCHAR(100) DEFAULT '',ADD email VARCHAR(100) DEFAULT '';UPDATE wenzel_contacts SET name='Synthetischer Ansprechpartner mit besonders langem Namen',role_title='Innendienst',email='test@example.invalid' WHERE id=1");exit;
}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
$pdo->exec('USE '.$db);(new \ReflectionProperty(\App\Core\Database::class,'pdo'))->setValue(null,$pdo);
if(is_string(getenv('WECONNECT_NUMBERING_ROUTE_TEST_SESSIONS')))session_save_path(getenv('WECONNECT_NUMBERING_ROUTE_TEST_SESSIONS'));
session_start();$_SESSION['csrf']='synthetic-numbering-csrf';
require $root.'/app/Helpers/helpers.php';
function csrf_check():void{verify_csrf();}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function page_back_action(string $url,string $label='Zurück'):void{}
function alert_saved():void{if(isset($_GET['saved']))echo '<div class="uk-alert-success" role="status">Einstellungen gespeichert.</div>';}
function page_start(string $title,string $subtitle=''):void {
 echo '<!doctype html><html lang="de"><head><meta name="viewport" content="width=device-width,initial-scale=1"><meta charset="utf-8"><title>'.e($title).'</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/company-picker.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Einstellungen</div><h1 class="wc-page-header__title">'.e($title).'</h1><p>'.e($subtitle).'</p></div></header>';
}
function page_end():void{echo '</main><script src="/assets/admin/company-picker.js"></script></body></html>';}
$router=require $root.'/app/Http/routes.php';
if(!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);echo 'Test route missing';}
}
