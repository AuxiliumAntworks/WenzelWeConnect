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
 final class TenantOfferBlocksFinish {
  public static array $calls=[];
  public static array $result=['status'=>'saved','changed'=>3];
  public function __construct(object $pdo){}
  public function finish(int $actor,int $tenant,int $offer,?string $ip,?string $agent):array{
   self::$calls[]=compact('actor','tenant','offer','ip','agent');return self::$result;
  }
 }
}
namespace App\Http\Controller {
 final class FinishRedirect extends \RuntimeException {public function __construct(public readonly string $url,public readonly int $status){parent::__construct($url);}}
 abstract class AbstractController {protected function redirect(string $url,int $status=302):never{throw new FinishRedirect($url,$status);}}
 final class OfferController {public static int $legacy=0;public function blocksFinishAll():void{self::$legacy++;}}
}
namespace {
 function csrf_check():void{if(($_POST['_csrf']??'')!=='valid')throw new \RuntimeException('CSRF');}
 function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
 require dirname(__DIR__).'/app/Http/Controller/TenantOfferBlocksFinishController.php';
 $assert=static function(bool $okay,string $message):void{if(!$okay)throw new \RuntimeException($message);};
 $controller=new \App\Http\Controller\TenantOfferBlocksFinishController();
 $_SERVER=['REQUEST_METHOD'=>'POST','REMOTE_ADDR'=>'192.0.2.1','HTTP_USER_AGENT'=>'Synthetic'];
 $_POST=['_csrf'=>'valid','offer_id'=>'12'];
 $redirect=static function()use($controller):\App\Http\Controller\FinishRedirect{try{$controller->finish();throw new \RuntimeException('Missing redirect');}catch(\App\Http\Controller\FinishRedirect $redirect){return $redirect;}};
 $r=$redirect();$assert($r->url==='/system/offers/show?tenant=2&id=12&blocks_finished=3#offer-blocks'&&$r->status===303,'Saved redirect changed');
 $assert(\App\Tenancy\TenantOfferBlocksFinish::$calls===[['actor'=>7,'tenant'=>2,'offer'=>12,'ip'=>'192.0.2.1','agent'=>'Synthetic']],'Current workspace or actor not used');
 foreach(['locked','schema']as$status){\App\Tenancy\TenantOfferBlocksFinish::$result=['status'=>$status,'changed'=>0];$r=$redirect();$assert($r->url==='/system/offers/show?tenant=2&id=12&blocks_finish_error='.$status.'#offer-blocks','Existing error redirect changed');}
 $_POST['extra']='1';$assert($controller->finish()==='Nicht unterstützte Formularfelder.'&&http_response_code()===422,'Unknown form field accepted');unset($_POST['extra']);
 $_POST['offer_id']='12x';$assert($controller->finish()==='Ungültiges Bausteinformular.'&&http_response_code()===422,'Malformed ID accepted');$_POST['offer_id']='12';
 \App\Tenancy\TenantCustomerRelation::$conflict=true;$assert($controller->finish()==='Arbeitsmandant gewechselt.'&&http_response_code()===409,'Workspace conflict accepted');\App\Tenancy\TenantCustomerRelation::$conflict=false;
 \App\Auth\Auth::$viewAs=true;$assert($controller->finish()==='Bausteine sind im Ansichtswechsel gesperrt.'&&http_response_code()===403,'View-as accepted');\App\Auth\Auth::$viewAs=false;
 $before=count(\App\Tenancy\TenantOfferBlocksFinish::$calls);
 $_POST['_csrf']='bad';try{$controller->finish();throw new \RuntimeException('CSRF accepted');}catch(\RuntimeException $error){$assert($error->getMessage()==='CSRF','Unexpected CSRF result');}$_POST['_csrf']='valid';
 $assert(count(\App\Tenancy\TenantOfferBlocksFinish::$calls)===$before,'Denied request reached write service');
 \App\Tenancy\OfferReadMode::$enabled=false;$assert($controller->finish()===''&&\App\Http\Controller\OfferController::$legacy===1,'Legacy fallback lost');
 echo "Offer blocks finish controller: old form, tenant/actor, success/error redirects, CSRF, malformed input, view-as and fallback passed.\n";
}
