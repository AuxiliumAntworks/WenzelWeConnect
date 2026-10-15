<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {public static function requireLogin():void {}}
}
namespace App\Core {final class Database {public static function pdo():object{return new \stdClass();}}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void {}}}
namespace App\Services {final class OfferFormValidationException extends \RuntimeException {}}
namespace App\Tenancy {
 final class OfferReadMode {public static bool $enabled=true;public static function enabled():bool{return self::$enabled;}}
 final class PermissionConflict extends \RuntimeException {}
 final class TenantCustomerRelation {
  public static bool $conflict=false;
  public static function context(object $pdo):array {
   if(self::$conflict)throw new PermissionConflict('Arbeitsmandant gewechselt.');
   return ['actor'=>7,'tenant'=>2];
  }
 }
 final class TenantOfferSalesPotential {
  public static array $calls=[];
  public static ?\Throwable $readFailure=null;
  public static ?\Throwable $writeFailure=null;
  public function __construct(object $pdo) {}
  public function offer(int $actor,int $tenant,int $offer):array {
   self::$calls[]=['read',$actor,$tenant,$offer];
   if(self::$readFailure)throw self::$readFailure;
   return ['id'=>$offer,'offer_number'=>'TEST','title'=>'Synthetic'];
  }
  public function save(int $actor,int $tenant,int $offer,array $post,?string $ip,?string $userAgent):void {
   self::$calls[]=['write',$actor,$tenant,$offer,$post];
   if(self::$writeFailure)throw self::$writeFailure;
  }
  public static function formData(array $offer):array{return ['ready'=>true,'amount'=>'','period'=>'year','closing_probability'=>null];}
 }
}
namespace App\Http\Controller {
 final class PotentialRedirect extends \RuntimeException {public function __construct(public readonly string $url,public readonly int $status){parent::__construct($url);}}
 abstract class AbstractController {
  protected function redirect(string $url,int $status=302):never{throw new PotentialRedirect($url,$status);}
  protected function render(string $view,array $data=[]):string{return $view.':'.($data['error']??'');}
 }
 final class OfferSalesPotentialController {public static int $legacy=0;public function edit():string{self::$legacy++;return 'legacy';}}
}
namespace {
 function csrf_check():void{if(($_POST['_csrf']??'')!=='valid')throw new \RuntimeException('CSRF');}
 function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
 require dirname(__DIR__).'/app/Http/Controller/TenantOfferSalesPotentialController.php';
 $assert=static function(bool $okay,string $message):void{if(!$okay)throw new \RuntimeException($message);};
 $controller=new \App\Http\Controller\TenantOfferSalesPotentialController();
 $_GET=['id'=>'12'];$_SERVER=['REQUEST_METHOD'=>'GET'];
 $assert($controller->edit()==='offers/sales-potential-edit:','Existing edit view was replaced');
 $assert(\App\Tenancy\TenantOfferSalesPotential::$calls[0]===['read',7,2,12],'GET lost active workspace');
 $_SERVER['REQUEST_METHOD']='POST';$_POST=['_csrf'=>'valid','offer_sales_potential_present'=>'1','expected_revenue'=>'100'];
 try {$controller->edit();throw new \RuntimeException('Missing redirect');}
 catch (\App\Http\Controller\PotentialRedirect $redirect) {
  $assert($redirect->url==='/system/offers/show?tenant=2&id=12&sales_potential_saved=1#offer-sales-potential'
   && $redirect->status===303,'POST redirect changed');
 }
 $calls=\App\Tenancy\TenantOfferSalesPotential::$calls;
 $assert(end($calls)===['write',7,2,12,$_POST],'POST lost tenant, actor or old form fields');
 \App\Tenancy\TenantOfferSalesPotential::$writeFailure=new \App\Services\OfferFormValidationException('sales_potential_invalid');
 $assert(str_contains($controller->edit(),'Bitte einen gültigen Umsatz')&&http_response_code()===422,'Validation error changed');
 \App\Tenancy\TenantOfferSalesPotential::$writeFailure=new \DomainException('Denied');
 $assert($controller->edit()==='Denied'&&http_response_code()===403,'Denied write reached success');
 \App\Tenancy\TenantOfferSalesPotential::$writeFailure=null;
 \App\Tenancy\TenantCustomerRelation::$conflict=true;
 $assert($controller->edit()==='Arbeitsmandant gewechselt.'&&http_response_code()===409,'Workspace change accepted');
 \App\Tenancy\TenantCustomerRelation::$conflict=false;
 $before=count(\App\Tenancy\TenantOfferSalesPotential::$calls);$_POST['_csrf']='wrong';
 try{$controller->edit();throw new \RuntimeException('CSRF accepted');}
 catch(\RuntimeException $error){$assert($error->getMessage()==='CSRF','Unexpected CSRF result');}
 $assert(count(\App\Tenancy\TenantOfferSalesPotential::$calls)===$before+1,'CSRF failure reached write service');
 $_GET['id']='12x';$assert($controller->edit()==='Angebot nicht gefunden.'&&http_response_code()===404,'Malformed offer ID accepted');
 \App\Tenancy\OfferReadMode::$enabled=false;
 $assert($controller->edit()==='legacy'&&\App\Http\Controller\OfferSalesPotentialController::$legacy===1,'Legacy fallback lost');
 echo "Offer sales-potential controller: unchanged view, old form, workspace, CSRF, error and legacy fallback passed.\n";
}
