<?php
declare(strict_types=1);
namespace App\Core { final class Database {public static function pdo():\PDO{return new class extends \PDO{public function __construct(){}};}} final class PageRuntime {public static function markNewStructure():void{}} }
namespace App\Auth {final class Auth {
 public static function requireLogin():void{$GLOBALS['guards'][]='login';if($GLOBALS['scenario']==='login')throw new \RuntimeException('login denied');}
 public static function requirePermission(string $p):void{$GLOBALS['guards'][]=$p;if($GLOBALS['scenario']===$p)throw new \RuntimeException('permission denied');}
 public static function isViewAsActive():bool{return $GLOBALS['scenario']==='viewas';}
 public static function isImpersonating():bool{return $GLOBALS['scenario']==='impersonation';}
}}
namespace App\Http {final class OfferModuleAccess{public static function requireReady():void{$GLOBALS['guards'][]='module';if($GLOBALS['scenario']==='module')throw new \RuntimeException('module disabled');}}
final class TenantTenderRouteBoundary{public static function enforce(string $p,bool $r):bool{return true;}}}
namespace App\Services {final class AddressMapSnapshotService{}}
namespace App\Tenancy {
 final class TenantCustomerDocumentMode{public static function selected():bool{return false;}}
 final class OfferReadMode{public static function enabled():bool{return $GLOBALS['scenario']!=='legacy';}}
 final class TenantCustomerRelation{public static function context(\PDO $p):array{if($GLOBALS['scenario']==='workspace')throw new \DomainException('Arbeitsmandant wurde gewechselt.');return ['actor'=>7,'tenant'=>2];}}
 final class TenantOfferAddressMaps {
  public function __construct(\PDO $p,\App\Services\AddressMapSnapshotService $s){}
  public function assign(int $a,int $t,int $o,int $m,bool $r,?string $ip,?string $ua):void{
   $GLOBALS['bound']=[$a,$t,$o,$m,$r];
   if($GLOBALS['scenario']==='sql')throw new \RuntimeException('SELECT secret FROM private_data');
   if($GLOBALS['scenario']==='denied'||$o<1||$m<1)throw new \DomainException('Angebot oder Karte nicht gefunden.');
  }
 }
}
namespace App\Http\Controller {
 final class RedirectCaptured extends \RuntimeException{}
 abstract class AbstractController{protected function redirect(string $u,int $status=302):never{$GLOBALS['redirect']=$u;throw new RedirectCaptured();}}
 final class OfferAddressMapController{public function assign():void{$GLOBALS['legacy']=true;}}
}
namespace {
 function csrf_check():void{$GLOBALS['guards'][]='csrf';if($GLOBALS['scenario']==='csrf')throw new RuntimeException('csrf denied');}
 require dirname(__DIR__).'/app/Http/Router.php';require dirname(__DIR__).'/app/Http/TenantOfferRouteBoundary.php';require dirname(__DIR__).'/app/Http/TenantAreaBoundary.php';if(!class_exists(\App\Tenancy\TenantRequestContext::class))require dirname(__DIR__).'/app/Tenancy/TenantRequestContext.php';
 require dirname(__DIR__).'/app/Http/Controller/TenantOfferAddressMapController.php';
 $router=require dirname(__DIR__).'/app/Http/routes.php';
 $routes=(new ReflectionProperty($router,'routes'))->getValue($router);$route=$routes['POST']['/system/offers/address-map'];
 if($route['handler']!==[App\Http\Controller\TenantOfferAddressMapController::class,'assign']||$route['access']!=='offers.edit'||!$route['tenantReady'])throw new RuntimeException('Wrong declared route');
 $checks=[];
 foreach(['legacy','add','remove','old_form','invalid_offer','invalid_map','denied','sql','workspace','viewas','impersonation','csrf','login','offers.edit','customers.view','module']as$scenario){
  $GLOBALS['scenario']=$scenario;$GLOBALS['guards']=[];unset($GLOBALS['bound'],$GLOBALS['redirect'],$GLOBALS['legacy']);
  $_POST=['offer_id'=>'12','map_id'=>'34'];if($scenario==='remove')$_POST['action']='remove';
  if($scenario==='invalid_offer')$_POST['offer_id']=['12'];if($scenario==='invalid_map')$_POST['map_id']='34wrong';
  try{$router->dispatch('POST','/system/offers/address-map');}catch(App\Http\Controller\RedirectCaptured){}catch(RuntimeException $e){if(!in_array($scenario,['csrf','login','offers.edit','customers.view','module'],true))throw $e;}
  if($scenario==='legacy'){if(empty($GLOBALS['legacy'])||isset($GLOBALS['bound']))throw new RuntimeException('Legacy path changed');}
  elseif(in_array($scenario,['csrf','login','offers.edit','customers.view','module'],true)){if(isset($GLOBALS['bound'])||isset($GLOBALS['redirect']))throw new RuntimeException('Failed guard dispatched');}
  else{
   foreach(['login','offers.edit','customers.view','module','csrf']as$guard)if(!in_array($guard,$GLOBALS['guards'],true))throw new RuntimeException('Guard missing');
   $url=$GLOBALS['redirect']??'';
   if(in_array($scenario,['add','remove','old_form'],true)){
    if($GLOBALS['bound']!==[7,2,12,34,$scenario==='remove']||$url!=='/system/offers/documents?tenant=2&id=12&map_saved=1')throw new RuntimeException('Binding or success changed');
   }elseif(!str_contains($url,'map_error=')||str_contains(urldecode($url),'secret'))throw new RuntimeException('Error contract/leak');
   if(in_array($scenario,['workspace','viewas','impersonation'],true)&&isset($GLOBALS['bound']))throw new RuntimeException('Context reached mutation');
  }
  $checks[]=$scenario;
 }
 echo json_encode(['count'=>count($checks),'passed'=>$checks,'actual_router_dispatch'=>true,'auth_and_storage_are_test_doubles'=>true],JSON_PRETTY_PRINT)."\n";
}
