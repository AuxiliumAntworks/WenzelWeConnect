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
namespace App\Core {final class Database {public static function optionalPdo():?\PDO{return null;}public static function pdo():\PDO{throw new \RuntimeException('No production database in routing preview');}}}
namespace App\Services {final class SalesAssignmentPolicy{public static function canManage():bool{return false;}}}
namespace App\Tenancy {final class NewsletterTenantScope{public static function menuTypes():array{return [];}}}
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(is_file($root.'/public'.$path))return false;
if($path!=='/system/tools/route-distance'){http_response_code(404);exit;}
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
require $root.'/app/bootstrap.php';require $root.'/app/Helpers/admin.php';
\App\Auth\Auth::requirePermission('customers.view');
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland','BE'=>'Belgien','NL'=>'Niederlande','GB'=>'Vereinigtes Königreich','TR'=>'Türkei'];
$initialRelations=[['sender'=>['company'=>'Synthetischer Absender','street'=>'Teststraße 1','zip'=>'1000','city'=>'Teststart','country_code'=>'DE'],'recipient'=>['company'=>'Synthetischer Empfänger mit sehr langem Unternehmensnamen','street'=>'Testweg 2','zip'=>'2000','city'=>'Testziel','country_code'=>'NL']]];
$canSaveRoutes=true;
include (isset($_GET['baseline']) ? (getenv('ROUTE_AREAS_BASELINE_DIR')?:$root.'/before').'/app/Views/tools/route-distance.php' : $root.'/app/Views/tools/route-distance.php');
}
