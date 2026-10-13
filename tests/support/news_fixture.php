<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static int $actor=1; public static bool $viewAs=false,$impersonating=false;
  public static function requireLogin():void{if(!self::user())throw new \DomainException('Anmeldung erforderlich.');}
  public static function user():?array{$s=\App\Core\Database::$db->prepare("SELECT * FROM users WHERE id=? AND status='active'");$s->execute([self::$actor]);return $s->fetch(\PDO::FETCH_ASSOC)?:null;}
  public static function isViewAsActive():bool{return self::$viewAs;}
  public static function isImpersonating():bool{return self::$impersonating;}
  public static function isSysadmin(?int $id=null):bool{return !self::$viewAs&&!self::$impersonating&&SysadminAccess::allows(\App\Core\Database::$db,$id??self::$actor);}
  public static function isSuperadmin(?int $id=null):bool{return self::isSysadmin($id);}
  public static function can(string $permission):bool{return false;}
 }
}
namespace App\Core { final class Database {public static \PDO $db;public static function pdo():\PDO{return self::$db;}public static function optionalPdo():?\PDO{return null;}} }
namespace {
 spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\')){ $p=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($p))require_once $p;}});
 function newsTestDb():PDO{
  $uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-news20261012';
  if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Not an isolated test instance');
  $class=getenv('NEWS_TEST_AUDIT')==='1'?App\Core\AuditedPDO::class:PDO::class;
  $p=new $class('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
  $server=$p->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
  if(realpath($server['path'])!==realpath($runtime.'/data')||(int)$server['isolated']!==1||$server['events']!=='OFF')throw new RuntimeException('Wrong server');
  return $p;
 }
 function newsTestSchema(PDO $p):void{
  $p->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(200),username VARCHAR(100),status VARCHAR(20)); INSERT INTO users VALUES(1,'News Sysadmin','admin','active'),(2,'Leser A','reader-a','active'),(3,'Gesperrt','locked','locked'),(4,'Superadmin','super','active'),(5,'Leser B','reader-b','active')");
  $p->exec("CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40));CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id));INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin');INSERT INTO user_roles VALUES(1,1),(3,1),(4,2)");
  $p->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(40),name VARCHAR(200),entry_domain VARCHAR(200),access_enabled INT);INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel','news.test',1),(2,'second','Zweiter Mandant mit einem langen Namen für die Darstellung','news.test',1),(3,'closed','Nicht freigegebener Mandant','news.test',0)");
  $p->exec("CREATE TABLE tenant_workspace_releases(tenant_id INT PRIMARY KEY,is_ready INT);INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,0);CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id));INSERT INTO user_tenant_memberships VALUES(2,1,'active'),(5,2,'active');CREATE TABLE user_tenant_preferences(user_id INT PRIMARY KEY,primary_tenant_id INT);INSERT INTO user_tenant_preferences VALUES(1,1),(2,1),(5,2)");
  $p->exec(file_get_contents(dirname(__DIR__,2).'/_database/migrations/407_system_news.sql'));
 }
 function newsTestData(array $changes=[]):array{return $changes+['title'=>'System-Neuigkeiten','body_html'=>'<p>Text mit <strong>Formatierung</strong> für {news.author}.</p>','tenant_id'=>'0','status'=>'published','news_date'=>'2026-10-12','news_time'=>'14:30'];}
}
