<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static bool $viewAs=false;
  public static bool $edit=true;
  public static function requireLogin():void {}
  public static function requirePermission(string $permission):void {}
  public static function isViewAsActive():bool{return self::$viewAs;}
  public static function isImpersonating():bool{return false;}
  public static function can(string $permission):bool{return self::$edit;}
 }
}
namespace App\Core {final class Database {public static function pdo():object{return new \stdClass();}}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void {}}}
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
 final class TenantOfferCooperationList {
  public static array $calls=[];
  public function __construct(object $pdo) {}
  public function data(int $actor,int $tenant,array $input):array {
   self::$calls[]=[$actor,$tenant,$input];
   return ['q'=>(string)($input['q']??''),'total'=>1,'pagination'=>[],
    'agreements'=>[['id'=>5,'offer_id'=>12,'agreement_number'=>'KV-001','can_delete'=>false]]];
  }
 }
 final class TenantOfferCooperationDelete {
  public static array $calls=[];
  public static ?\Throwable $failure=null;
  public function __construct(object $pdo) {}
  public function delete(int $actor,int $tenant,int $id,string $number,?string $ip,?string $userAgent):array {
   self::$calls[]=[$actor,$tenant,$id,$number];
   if($id<1 && $number==='')throw new \InvalidArgumentException('Agreement missing');
   if(self::$failure)throw self::$failure;
   return ['offer_id'=>12,'agreement_number'=>'KV-001'];
  }
 }
}
namespace App\Http\Controller {
 final class CooperationRedirect extends \RuntimeException {public function __construct(public readonly string $url){parent::__construct($url);}}
 abstract class AbstractController {
  protected function redirect(string $url,int $status=302):never{throw new CooperationRedirect($url);}
  protected function render(string $view,array $data=[]):string{return $view.':'.json_encode($data,JSON_UNESCAPED_UNICODE);}
 }
 final class OfferController {
  public static int $legacyList=0,$legacyDelete=0;
  public function cooperations():string{self::$legacyList++;return 'legacy-list';}
  public function cooperationDelete():void{self::$legacyDelete++;}
 }
}
namespace {
 function csrf_check():void{if(($_POST['_csrf']??'')!=='valid')throw new \RuntimeException('CSRF');}
 function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
 require dirname(__DIR__).'/app/Http/Controller/TenantOfferCooperationController.php';
 $assert=static function(bool $okay,string $message):void{if(!$okay)throw new \RuntimeException($message);};
 $controller=new \App\Http\Controller\TenantOfferCooperationController();
 $_GET=['q'=>'KV-001'];
 $view=$controller->index();
 $assert(str_contains($view,'offers/cooperations')&&str_contains($view,'"canDeleteCooperations":true'),
  'Original overview contract or edit right lost');
 $assert(\App\Tenancy\TenantOfferCooperationList::$calls[0]===[7,2,$_GET],'Overview lost current workspace/filter');
 \App\Auth\Auth::$edit=false;
 $assert(str_contains($controller->index(),'"canDeleteCooperations":false'),'Global edit right ignored');
 \App\Auth\Auth::$edit=true;
 $_POST=['_csrf'=>'valid','agreement_id'=>'5','return_to'=>'offer'];
 try {$controller->delete();throw new \RuntimeException('Missing offer redirect');}
 catch(\App\Http\Controller\CooperationRedirect $redirect) {
  $assert($redirect->url==='/system/offers/show?tenant=2&id=12&cooperation_deleted=1&cooperation_number=KV-001',
   'Offer deletion redirect changed');
 }
 $assert(\App\Tenancy\TenantOfferCooperationDelete::$calls[0]===[7,2,5,''],'Delete lost actor/tenant/form ID');
 $_POST['return_to']='cooperations';
 try {$controller->delete();throw new \RuntimeException('Missing list redirect');}
 catch(\App\Http\Controller\CooperationRedirect $redirect) {
  $assert($redirect->url==='/system/offers/cooperations?tenant=2&deleted=1&cooperation_number=KV-001',
   'List deletion redirect changed');
 }
 \App\Tenancy\TenantOfferCooperationDelete::$failure=new \DomainException('Private object');
 $error=$controller->delete();
 $assert(str_contains($error,'offers/cooperation-delete-error')&&str_contains($error,'Kooperationsvereinbarung nicht verfügbar.')
  && !str_contains($error,'Private object')&&http_response_code()===403,'Denial leaked or wrong error view');
 \App\Tenancy\TenantOfferCooperationDelete::$failure=null;
 $_POST['agreement_id']=['5'];
 $assert(str_contains($controller->delete(),'offers/cooperation-delete-error')
  && end(\App\Tenancy\TenantOfferCooperationDelete::$calls)===[7,2,0,''],
  'Malformed array ID was coerced into a real agreement');
 $_POST['agreement_id']='5';
 \App\Tenancy\TenantCustomerRelation::$conflict=true;
 $assert($controller->index()==='Arbeitsmandant gewechselt.'&&http_response_code()===409,'List workspace conflict accepted');
 \App\Tenancy\TenantCustomerRelation::$conflict=false;
 $before=count(\App\Tenancy\TenantOfferCooperationDelete::$calls);$_POST['_csrf']='wrong';
 try{$controller->delete();throw new \RuntimeException('CSRF accepted');}
 catch(\RuntimeException $error){$assert($error->getMessage()==='CSRF','Unexpected CSRF result');}
 $assert(count(\App\Tenancy\TenantOfferCooperationDelete::$calls)===$before,'CSRF failure reached delete service');
 \App\Auth\Auth::$viewAs=true;
 $assert($controller->index()==='Kooperationsvereinbarungen sind im Ansichtswechsel gesperrt.'
  && http_response_code()===403,'View-as list accepted');
 \App\Auth\Auth::$viewAs=false;
 \App\Tenancy\OfferReadMode::$enabled=false;
 $assert($controller->index()==='legacy-list'&&\App\Http\Controller\OfferController::$legacyList===1,
  'Legacy list fallback lost');
 $assert($controller->delete()===''&&\App\Http\Controller\OfferController::$legacyDelete===1,
  'Legacy delete fallback lost');
 echo "Offer cooperation controller: current tenant, row contract, CSRF, redirects, error view and legacy fallback passed.\n";
}
