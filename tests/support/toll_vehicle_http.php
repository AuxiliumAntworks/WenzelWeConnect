<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {
 public static function can(string $p):bool{return empty($_GET['restricted'])&&$p!=='settings.view';}
 public static function isSysadmin(int $id=0):bool{return empty($_GET['restricted']);}
 public static function isSuperadmin(int $id=0):bool{return self::isSysadmin($id);}
 public static function user():array{return ['id'=>1,'name'=>'Routing-Testbenutzer'];}
 public static function viewAsRoleId():?int{return null;}
 public static function isViewAsActive():bool{return false;}
 public static function isImpersonating():bool{return false;}
 public static function requireLogin():void{}
 public static function requirePermission(string $p):void{if(!self::can($p)){http_response_code(403);exit('Forbidden');}}
}}
namespace App\Core {final class Database {public static function optionalPdo():?\PDO{return null;}public static \PDO $connection;public static function pdo():\PDO{return self::$connection;}}}
namespace App\Services {function curl_init(...$args){throw new \RuntimeException('External HTTP is forbidden in the local vehicle test');}final class SalesAssignmentPolicy{public static function canManage():bool{return false;}}}
namespace App\Tenancy {final class NewsletterTenantScope{public static function menuTypes():array{return [];}}}
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(is_file($root.'/public'.$path))return false;
if(!in_array($path,['/system/tools/route-distance','/system/tools/route-distance/calculate','/system/tools/route-distance/save'],true)){http_response_code(404);exit;}
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
require __DIR__.'/toll_fixture.php';$fixture=json_decode(file_get_contents($root.'/toll-vehicle-fixture.json'),true);\App\Core\Database::$connection=tollTestConnection($fixture['database']);$_SESSION['user_id']=1;putenv('ROUTE_OSRM_BASE_URL=https://synthetic-router.invalid');
require $root.'/app/bootstrap.php';require $root.'/app/Helpers/admin.php';verify_csrf();
\App\Auth\Auth::requirePermission('customers.view');
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland','BE'=>'Belgien','NL'=>'Niederlande','GB'=>'Vereinigtes Königreich','TR'=>'Türkei'];
if($_SERVER['REQUEST_METHOD']==='POST'){(require $root.'/app/Http/routes.php')->dispatch('POST',$path);return;}
$initialRelations=isset($_GET['route_id'])?\App\Services\RouteAddressService::initialRelations(\App\Core\Database::pdo(),$_GET):[['sender'=>$fixture['sender'],'recipient'=>$fixture['recipient']]];
$canSaveRoutes=true;
include (isset($_GET['baseline']) ? (getenv('ROUTE_AREAS_BASELINE_DIR')?:$root.'/before').'/app/Views/tools/route-distance.php' : $root.'/app/Views/tools/route-distance.php');
}
