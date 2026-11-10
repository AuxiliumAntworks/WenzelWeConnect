<?php
declare(strict_types=1);
// Controller dispatch for /system/offers/status-update: existing offer-page form (offer_id) vs. signed pilot form.
namespace App\Auth {
 final class Auth {
  public static bool $viewAs=false;public static bool $canEdit=true;
  public static function requireLogin():void {}
  public static function requirePermission(string $permission):void{if($permission!=='offers.edit'||!self::$canEdit)throw new \RuntimeException('RBAC '.$permission);}
  public static function isViewAsActive():bool{return self::$viewAs;}
  public static function isImpersonating():bool{return false;}
  public static function user():array{return ['id'=>7];}
 }
}
namespace App\Core {final class Database {public static function pdo():object{return new \stdClass();}}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void {}}}
namespace App\Tenancy {
 final class OfferReadMode {public static bool $enabled=true;public static function enabled():bool{return self::$enabled;}}
 final class PermissionConflict extends \RuntimeException {}
 final class PermissionFormContext {public static function verify(...$args):array{throw new \DomainException('Signed pilot path');}}
 final class TenantOfferStatus {public static bool $enabled=false;public static function enabled():bool{return self::$enabled;}}
 final class TenantCustomerRelation {
  public static bool $conflict=false;
  public static function context(object $pdo,...$args):array{
   if(self::$conflict)throw new PermissionConflict('Arbeitsmandant gewechselt.');
   return ['actor'=>7,'tenant'=>3];
  }
 }
 final class TenantOfferStatusTransition {
  public static array $calls=[];public static array $result=['error'=>'','archive_error'=>'','archived'=>false,'approval_reset'=>false];
  public static ?\Throwable $failure=null;
  public function __construct(object $pdo,string $root){}
  public function update(int $actor,int $tenant,int $offer,array $input):array{
   self::$calls[]=compact('actor','tenant','offer','input');
   if(self::$failure)throw self::$failure;
   return self::$result;
  }
 }
}
namespace App\Http\Controller {
 final class StatusRedirect extends \RuntimeException {public function __construct(public readonly string $url,public readonly int $status){parent::__construct($url);}}
 abstract class AbstractController {protected function redirect(string $url,int $status=302):never{throw new StatusRedirect($url,$status);}}
 final class OfferController {public static int $legacy=0;public function statusUpdate():void{self::$legacy++;}}
}
namespace {
 function csrf_check():void{if(($_POST['_csrf']??'')!=='valid')throw new \RuntimeException('CSRF');}
 function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
 require dirname(__DIR__).'/app/Http/Controller/TenantOfferStatusController.php';
 use App\Tenancy\TenantOfferStatusTransition as T;
 $assert=static function(bool $okay,string $message):void{if(!$okay)throw new \RuntimeException($message);};
 $controller=new \App\Http\Controller\TenantOfferStatusController();
 $redirect=static function()use($controller):\App\Http\Controller\StatusRedirect{try{$controller->update();throw new \RuntimeException('Missing redirect');}catch(\App\Http\Controller\StatusRedirect $redirect){return $redirect;}};
 $base='/system/offers/show?tenant=3&id=12';

 // Existing select form of the offer page; works without the pilot flag TENANT_OFFER_STATUS_WRITES.
 $_POST=['_csrf'=>'valid','offer_id'=>'12','status'=>'sent'];
 $r=$redirect();$assert($r->url===$base.'&status_saved=1'&&$r->status===303,'Saved redirect changed');
 $assert(T::$calls===[['actor'=>7,'tenant'=>3,'offer'=>12,'input'=>$_POST]],'Workspace tenant, actor or form lost');
 T::$result=['error'=>'','archive_error'=>'','archived'=>true,'approval_reset'=>false];$assert($redirect()->url===$base.'&status_saved=1&pdf_archived=1','Archive notice lost');
 T::$result=['error'=>'','archive_error'=>'x','archived'=>true,'approval_reset'=>false];$assert($redirect()->url===$base.'&status_saved=1&pdf_archive_error=1','Archive error notice lost');
 T::$result=['error'=>'rejection_reason','archive_error'=>'','archived'=>false,'approval_reset'=>false];$assert($redirect()->url===$base.'&status_error=rejection_reason#offer-rejection-modal','Rejection modal reopen lost');
 T::$result=['error'=>'invalid','archive_error'=>'','archived'=>false,'approval_reset'=>false];$assert($redirect()->url===$base.'&status_error=1','Invalid status notice lost');
 T::$result=['error'=>'','archive_error'=>'','archived'=>false,'approval_reset'=>false];
 // Rejection modal form.
 $_POST=['_csrf'=>'valid','offer_id'=>'12','status'=>'rejected','rejection_reason_id'=>'1','rejection_note'=>'x'];$redirect();
 $assert(end(T::$calls)['input']===$_POST,'Rejection fields not forwarded');
 // Failures.
 T::$failure=new \InvalidArgumentException('Ungültig');$assert($redirect()->url===$base.'&status_error=1','Service validation error not shown as notice');
 T::$failure=new \DomainException('Kein Recht');$assert($controller->update()==='Kein Recht'&&http_response_code()===403,'Denied change redirected as success');
 T::$failure=new \App\Tenancy\PermissionConflict('Geändert');$assert($controller->update()==='Geändert'&&http_response_code()===409,'Conflict not reported');T::$failure=null;
 \App\Tenancy\TenantCustomerRelation::$conflict=true;$assert($controller->update()==='Arbeitsmandant gewechselt.'&&http_response_code()===409,'Workspace conflict accepted');\App\Tenancy\TenantCustomerRelation::$conflict=false;
 $calls=count(T::$calls);
 foreach(['12x','0','012',''] as $id){$_POST['offer_id']=$id;$assert($controller->update()==='Ungültiges Angebotsformular.'&&http_response_code()===422,'Malformed ID accepted: '.$id);}
 $_POST['offer_id']='12';$_POST['context']='x';$assert($controller->update()==='Nicht unterstützte Formularfelder.'&&http_response_code()===422,'Foreign fields accepted');unset($_POST['context']);
 \App\Auth\Auth::$viewAs=true;$assert($controller->update()==='Statusänderung ist im Ansichtswechsel gesperrt.'&&http_response_code()===403,'View-as accepted');\App\Auth\Auth::$viewAs=false;
 \App\Auth\Auth::$canEdit=false;try{$controller->update();throw new \LogicException('RBAC skipped');}catch(\RuntimeException $error){$assert($error->getMessage()==='RBAC offers.edit','Unexpected RBAC result');}\App\Auth\Auth::$canEdit=true;
 $_POST['_csrf']='bad';try{$controller->update();throw new \LogicException('CSRF accepted');}catch(\RuntimeException $error){$assert($error->getMessage()==='CSRF','Unexpected CSRF result');}$_POST['_csrf']='valid';
 $assert(count(T::$calls)===$calls,'Denied request reached service');
 // Signed pilot form (no offer_id) keeps its flag gate.
 $_POST=['_csrf'=>'valid','context'=>'c','signature'=>'s','status'=>'review'];
 $assert($controller->update()==='Mandantenbezogene Statusänderungen sind nicht freigegeben.'&&http_response_code()===403,'Pilot flag gate changed');
 $assert(count(T::$calls)===$calls,'Pilot form reached full transition');
 // Outside tenant offer mode: delivered legacy controller.
 \App\Tenancy\OfferReadMode::$enabled=false;$_POST=['_csrf'=>'valid','offer_id'=>'12','status'=>'sent'];
 $assert($controller->update()===''&&\App\Http\Controller\OfferController::$legacy===1&&count(T::$calls)===$calls,'Legacy fallback lost');
 echo "Offer status controller: offer-page form in tenant mode, notices, rejection modal, rights/CSRF/view-as, malformed input, pilot flag gate and legacy fallback passed.\n";
}
