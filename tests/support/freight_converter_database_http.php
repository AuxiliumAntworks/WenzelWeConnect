<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static function user():array {return ['id'=>(int)($_SESSION['user_id']??7),'name'=>(($_SESSION['user_id']??7)===8?'Anna Beispiel':'Werner Moritz')];}
  public static function requireLogin():void {if(empty($_SESSION['user_id'])){http_response_code(401);exit;}}
  public static function isImpersonating():bool{return false;}public static function isViewAsActive():bool{return false;}
  public static function can(string $p):bool{return false;}public static function isSysadmin(int $id=0):bool{return false;}public static function isSuperadmin(int $id=0):bool{return false;}
 }
}
namespace App\Core {final class Database {public static \PDO $connection;public static function pdo():\PDO{return self::$connection;}public static function optionalPdo():?\PDO{return null;}}}
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$base=dirname(__DIR__,2);
if(is_file($base.'/public'.$path))return false;
if(str_starts_with($path,'/asset/')){header('Content-Type: image/svg+xml');echo '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="35"><text y="25">WENZEL</text></svg>';return;}
require $base.'/app/bootstrap.php';require $base.'/app/Helpers/admin.php';
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
if(isset($_GET['actor']))$_SESSION['user_id']=(int)$_GET['actor'];else $_SESSION['user_id']??=7;
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Unsafe runtime');
$cfg=json_decode(file_get_contents($base.'/freight-test-fixture.json'),true);
if(!preg_match('/^weconnect_freight_[a-f0-9]{12}$/D',$cfg['database']))throw new RuntimeException('Unsafe database');
$pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$cfg['database'].';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$info=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
if(realpath($info['d'])!==realpath($runtime.'/data')||(int)$info['n']!==1||$info['e']!=='OFF')throw new RuntimeException('Not isolated');
App\Core\Database::$connection=$pdo;putenv('TENANT_WORKSPACE_UI=0');
if(str_starts_with($path,'/system/tools/freight-converter')){(require $base.'/app/Http/routes.php')->dispatch($_SERVER['REQUEST_METHOD'],$path);return;}
http_response_code(404);echo 'Not found';
}
