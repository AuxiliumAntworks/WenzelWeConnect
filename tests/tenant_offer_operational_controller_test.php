<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static bool $viewAs=false;
  public static function requireLogin():void {}
  public static function isViewAsActive():bool{return self::$viewAs;}
  public static function isImpersonating():bool{return false;}
 }
}
namespace App\Core {final class Database {public static function pdo():object{return new \stdClass();}}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void {}}}
namespace App\Tenancy {
 final class OfferReadMode {public static bool $enabled=true;public static function enabled():bool{return self::$enabled;}}
 final class PermissionConflict extends \RuntimeException {}
 final class TenantCustomerRelation {
  public static bool $conflict=false;
  public static function context(object $pdo):array{
   if(self::$conflict)throw new PermissionConflict('Arbeitsmandant gewechselt.');
   return ['actor'=>7,'tenant'=>2];
  }
 }
 final class TenantOfferOperationalData {
  public static array $calls=[];
  public static ?\Throwable $failure=null;
  public function __construct(object $pdo){}
  public function update(int $actor,int $tenant,int $offer,array $input):array{
   self::$calls[]=compact('actor','tenant','offer','input');
   if(self::$failure)throw self::$failure;
   return ['before'=>[],'after'=>[]];
  }
 }
}
namespace App\Http\Controller {
 final class OperationalRedirect extends \RuntimeException {public function __construct(public readonly string $url,public readonly int $status){parent::__construct($url);}}
 abstract class AbstractController {protected function redirect(string $url,int $status=302):never{throw new OperationalRedirect($url,$status);}}
 final class OfferController {public static int $legacy=0;public function operationalDataUpdate():void{self::$legacy++;}}
}
namespace {
 function csrf_check():void{if(($_POST['_csrf']??'')!=='valid')throw new \RuntimeException('CSRF');}
 function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
 require dirname(__DIR__).'/app/Http/Controller/TenantOfferOperationalDataController.php';
 $assert=static function(bool $okay,string $message):void{if(!$okay)throw new \RuntimeException($message);};
 $controller=new \App\Http\Controller\TenantOfferOperationalDataController();
 $_SERVER=['REQUEST_METHOD'=>'POST'];$_POST=['_csrf'=>'valid','offer_id'=>'12','order_action'=>'add','order_system'=>'shippingnet','order_number'=>'SN-01'];
 $redirect=static function()use($controller):\App\Http\Controller\OperationalRedirect{try{$controller->update();throw new \RuntimeException('Missing redirect');}catch(\App\Http\Controller\OperationalRedirect $redirect){return $redirect;}};
 $r=$redirect();$assert($r->url==='/system/offers/show?tenant=2&id=12&operational_saved=1#offer-operational-data'&&$r->status===303,'Saved redirect changed');
 $calls=\App\Tenancy\TenantOfferOperationalData::$calls;
 $assert(count($calls)===1&&$calls[0]['actor']===7&&$calls[0]['tenant']===2&&$calls[0]['offer']===12&&$calls[0]['input']===$_POST,'Current workspace, actor or old form lost');
 $_POST=['_csrf'=>'valid','offer_id'=>'12','shippingnet_order_number'=>'STALE'];$redirect();$assert(count(\App\Tenancy\TenantOfferOperationalData::$calls)===2,'Open legacy form was rejected before service');
 \App\Tenancy\TenantOfferOperationalData::$failure=new \InvalidArgumentException('Stale');$r=$redirect();$assert($r->url==='/system/offers/show?tenant=2&id=12&operational_error=1#offer-operational-data','Existing error notice changed');
 \App\Tenancy\TenantOfferOperationalData::$failure=new \DomainException('Denied');$assert($controller->update()==='Denied'&&http_response_code()===403,'Denied operation redirected as success');\App\Tenancy\TenantOfferOperationalData::$failure=null;
 \App\Tenancy\TenantCustomerRelation::$conflict=true;$assert($controller->update()==='Arbeitsmandant gewechselt.'&&http_response_code()===409,'Workspace conflict accepted');\App\Tenancy\TenantCustomerRelation::$conflict=false;
 $_POST['offer_id']='12x';$assert($controller->update()==='Ungültiges Angebotsformular.'&&http_response_code()===422,'Malformed ID accepted');$_POST['offer_id']='12';
 \App\Auth\Auth::$viewAs=true;$assert($controller->update()==='Operative Auftragsdaten sind im Ansichtswechsel gesperrt.'&&http_response_code()===403,'View-as accepted');\App\Auth\Auth::$viewAs=false;
 $before=count(\App\Tenancy\TenantOfferOperationalData::$calls);$_POST['_csrf']='bad';try{$controller->update();throw new \RuntimeException('CSRF accepted');}catch(\RuntimeException $error){$assert($error->getMessage()==='CSRF','Unexpected CSRF result');}$_POST['_csrf']='valid';
 $assert(count(\App\Tenancy\TenantOfferOperationalData::$calls)===$before,'Denied request reached service');
 \App\Tenancy\OfferReadMode::$enabled=false;$assert($controller->update()===''&&\App\Http\Controller\OfferController::$legacy===1,'Legacy fallback lost');
 echo "Offer operational controller: existing forms, tenant/actor, notices, CSRF, view-as, context conflict and fallback passed.\n";
}
