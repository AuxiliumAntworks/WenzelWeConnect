<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static function user():?array {return ['id'=>(int)($_SESSION['test_actor']??1),'name'=>'Synthetischer Prüfer','username'=>'synthetic','status'=>'active'];}
  public static function requireLogin():void {}
  public static function can(string $permission):bool {return in_array($permission,['customers.view','tenders.view','customers.edit','tenders.edit'],true)&&(!(int)($_SESSION['test_readonly']??0)||!str_ends_with($permission,'.edit'));}
  public static function requirePermission(string $permission):void {if(!self::can($permission))throw new \DomainException('Kein Recht.');}
  public static function isViewAsActive():bool {return !empty($_SESSION['test_view_as']);}
  public static function isImpersonating():bool {return !empty($_SESSION['test_impersonation']);}
  public static function isSysadmin(?int $id=null):bool {return !self::isViewAsActive()&&!self::isImpersonating()&&SysadminAccess::allows(\App\Core\Database::pdo(),$id??self::user()['id']);}
  public static function isSuperadmin(?int $id=null):bool {return self::isSysadmin($id);}
 }
}
namespace App\Core {final class Database {public static \PDO $db;public static function pdo():\PDO {return self::$db;}public static function optionalPdo():?\PDO {return null;}}}
namespace App\Tenancy {
 final class TenantCustomerRelation {
  public static function tenderContext(\PDO $pdo):array {
   $tenant=(int)($_SESSION['test_tenant']??1);
   if(isset($_GET['tenant'])&&(int)$_GET['tenant']!==$tenant)throw new \DomainException('Arbeitsmandant gewechselt.');
   return ['actor'=>\App\Auth\Auth::user()['id'],'tenant'=>$tenant,'workspace'=>'synthetic-'.(int)($_SESSION['test_revision']??1)];
  }
 }
}
namespace {
 spl_autoload_register(static function(string $c):void {if(str_starts_with($c,'App\\')){ $p=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($p))require_once $p;}});
 function originalPreviewDb():PDO {
  $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid();
  if(is_link($runtime)||fileowner($runtime)!==posix_geteuid()||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Not synthetic instance');
  $p=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
  $server=$p->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
  if(realpath($server['path'])!==realpath($runtime.'/data')||(int)$server['isolated']!==1||$server['events']!=='OFF')throw new RuntimeException('Wrong server');return $p;
 }
}
