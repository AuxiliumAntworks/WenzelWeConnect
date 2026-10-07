<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static function requireLogin():void{if(!empty($GLOBALS['anonymous']))throw new \DomainException('login');}
  public static function requirePermission(string $p):void{$GLOBALS['permission'][]=$p;if(!empty($GLOBALS['deny']))throw new \DomainException('permission');}
  public static function isViewAsActive():bool{return !empty($GLOBALS['viewas']);}
  public static function isImpersonating():bool{return !empty($GLOBALS['impersonating']);}
 }
}
namespace App\Services {final class OfferApprovalService{public static function customerSendAllowed(...$args):bool{return true;}}}
namespace App\Core {final class Database {public static function pdo():\PDO{return new \PDO('sqlite::memory:');}}final class PageRuntime{public static function markNewStructure():void{}}}
namespace App\Http {final class TenantOfferRouteBoundary{public static function enforce(...$args):bool{return true;}}final class TenantTenderRouteBoundary{public static function enforce(...$args):bool{return true;}}}
namespace App\Tenancy {
 final class TenantOfferAccess{public function __construct(\PDO $p){}public function offer(...$args):array{return ['id'=>42,'status'=>'sent','offer_number'=>'TEST'];}}
 final class TenantOfferContentSnapshot{public function __construct(\PDO $p){}public function fingerprint(...$args):string{return str_repeat('b',64);}}
 final class TenantOfferDelivery{public function __construct(\PDO $p,string $r){}public function history(...$args):array{return [['id'=>501,'status'=>'uncertain']];}public function allowedToReconcile(...$args):bool{return empty($GLOBALS['deny_review']);}public static function reconcilable(array $d):bool{return $d['status']==='uncertain';}public function reconcile(...$args):string{$GLOBALS['reconcile_args']=$args;return 'sent';}public function followUpStatus():string{return 'none';}}
 final class TenantOfferMailResult{public function __construct(\PDO $p){}public function reconciliation(...$args):array{$GLOBALS['result_args']=$args;if(!empty($GLOBALS['deny_result']))throw new \DomainException('result denied');return ['result'=>'sent','feedback'=>['mail_followup_error'=>1,'pdf_archive_error'=>1]];}}
 final class TenantOfferSentNotification{public function __construct(\PDO $p){}public function history(...$args):array{return [];}}
 final class TenantOfferSentLead{public function __construct(\PDO $p){}public function history(...$args):array{return [];}}
 final class OfferReadMode {public static bool $enabled=true;public static function enabled():bool{return self::$enabled;}}
 final class TenantCustomerRelation{public static function context(\PDO $pdo):array{return ['actor'=>11,'tenant'=>7,'workspace'=>'workspace'];}}
 final class TenantOfferMailPageData {
  public function __construct(\PDO $pdo){}
  public function data(int $actor,int $tenant,int $id,string $workspace,string $secret):array{
   $GLOBALS['page_args']=[$actor,$tenant,$id,$workspace];if(!empty($GLOBALS['page_deny']))throw new \DomainException('denied');
   return ['error'=>$GLOBALS['page_error']??'','id'=>$id,'mailForm'=>TenantOfferMailForm::sign($actor,$tenant,$id,$workspace,str_repeat('b',64),$secret)];
  }
 }
 final class TenantOfferMailSubmission {
  public function __construct(\PDO $pdo,string $root){}
  public function submit(int $actor,int $tenant,int $id,string $workspace,string $secret,array $input):string{
   $r=TenantOfferMailForm::request($actor,$tenant,$id,$workspace,$secret,$input);$GLOBALS['submissions'][]=[$actor,$tenant,$id,$r];
   return '/system/offers/show?id=42&tenant=7&mail_sent=1';
  }
 }
}
namespace App\Http\Controller {
 final class CapturedRedirect extends \Exception{public function __construct(public string $url,public int $status){parent::__construct('redirect');}}
 abstract class AbstractController{protected function render(string $v,array $d):string{$GLOBALS['render']=[$v,$d];return 'render:'.$v;}protected function redirect(string $u,int $s=302):never{throw new CapturedRedirect($u,$s);}}
 final class OfferController{public function sendMail():void{$GLOBALS['legacy']=true;}}
}
namespace {
 function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
 function csrf_check():void{if(!empty($GLOBALS['csrf_bad']))throw new DomainException('csrf');$GLOBALS['csrf_checked']=true;}
 spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\')){ $f=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($f))require_once $f;}});
 function ensure(bool $c,string $m):void{if(!$c)throw new RuntimeException($m);}
 $router=require dirname(__DIR__).'/app/Http/routes.php';$_SESSION=[];$_GET=['id'=>'42','tenant'=>'7'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
 ob_start();$router->dispatch('GET','/system/offers/send-mail');$html=ob_get_clean();
 ensure($html==='render:offers/send-mail'&&$GLOBALS['page_args']===[11,7,42,'workspace'],'GET did not reach full existing form');
 ensure(strlen($_SESSION['tenant_permission_form_key'])===64&&in_array('offers.mail',$GLOBALS['permission'],true),'Session or outer grant absent');
 $posted=$GLOBALS['render'][1]['mailForm']+['offer_id'=>'42','to_email'=>'to@example.invalid','subject'=>'Edited subject','body'=>'<p>Editor body</p>','cc_email'=>'cc@example.invalid','bcc_email'=>'bcc@example.invalid','reply_to_email'=>'reply@example.invalid','sender_mailbox_id'=>'23'];
 $_POST=$posted;$_SERVER['REQUEST_METHOD']='POST';$GLOBALS['submissions']=[];
 try{$router->dispatch('POST','/system/offers/send-mail');throw new RuntimeException('No redirect');}catch(App\Http\Controller\CapturedRedirect $r){ensure($r->status===303&&str_contains($r->url,'mail_sent=1'),'POST redirect changed');}
 ensure($GLOBALS['csrf_checked']&&count($GLOBALS['submissions'])===1&&$GLOBALS['submissions'][0][3]['input']['body']===$posted['body'],'CSRF or original content lost');
 $controller=new App\Http\Controller\TenantOfferMailController();
 foreach(['csrf_bad','viewas','impersonating']as$flag){$GLOBALS[$flag]=true;$GLOBALS['submissions']=[];http_response_code(200);$controller->mail();ensure(http_response_code()===403&&$GLOBALS['submissions']===[],$flag.' bypass');unset($GLOBALS[$flag]);}
 foreach(['anonymous','deny']as$flag){$GLOBALS[$flag]=true;$GLOBALS['submissions']=[];try{$controller->mail();throw new RuntimeException('Access allowed');}catch(DomainException){}ensure($GLOBALS['submissions']===[],$flag.' reached submit');unset($GLOBALS[$flag]);}
 foreach(['tenant'=>8,'subject'=>43,'workspace'=>'other','actor'=>12,'type'=>'offer_operation']as$key=>$value){
  $f=App\Tenancy\PermissionFormContext::verify($posted['context'],$posted['signature'],$_SESSION['tenant_permission_form_key'],11);$f[$key]=$value;
  $_POST=App\Tenancy\PermissionFormContext::sign($f,$_SESSION['tenant_permission_form_key'])+array_diff_key($posted,['context'=>1,'signature'=>1]);
  $GLOBALS['submissions']=[];http_response_code(200);$controller->mail();ensure(in_array(http_response_code(),[403,409],true)&&$GLOBALS['submissions']===[],'Forged '.$key.' accepted');
 }
 $_POST=$posted;unset($_POST['signature']);http_response_code(200);$controller->mail();ensure(http_response_code()===422,'Unsigned old form accepted');
 $_SERVER['REQUEST_METHOD']='GET';$_POST=[];$_SESSION=[];$GLOBALS['page_deny']=true;$controller->mail();ensure($_SESSION===[],'Denied GET wrote signing key');unset($GLOBALS['page_deny']);
 $GLOBALS['page_error']='approval';ensure($controller->mail()==='render:offers/mail-unavailable','Approval state replaced');unset($GLOBALS['page_error']);
 $_GET['id']=[];http_response_code(200);$controller->mail();ensure(http_response_code()===422,'Array ID accepted');$_GET['id']='42';
 $_SERVER['REQUEST_METHOD']='DELETE';$controller->mail();ensure(http_response_code()===405,'Unsupported method accepted');
 $_SERVER['REQUEST_METHOD']='GET';$_GET=['id'=>'42','tenant'=>'7','review_delivery'=>'501'];
 $operations=new App\Http\Controller\TenantOfferOperationController();
 ensure($operations->mail()==='render:tenancy/offer-operation'&&$GLOBALS['render'][1]['forms']===[]&&isset($GLOBALS['render'][1]['reconcileForms'][501]),'Approved clarification link did not reach existing signed workflow');
 foreach(['999','bad']as$v){$_GET['review_delivery']=$v;http_response_code(200);$operations->mail();ensure(http_response_code()===403,'Foreign review ID accepted');}
 $_GET['review_delivery']='501';$GLOBALS['deny_review']=true;$operations->mail();ensure(http_response_code()===403,'Missing clarification right bypassed');unset($GLOBALS['deny_review']);
 $_SERVER['REQUEST_METHOD']='POST';$operations->mail();ensure(http_response_code()===422,'Review URL exposed old plain composer POST');unset($_GET['review_delivery']);
 $_SERVER['REQUEST_METHOD']='GET';$_GET['result']='sent';$_GET['follow_up']='sent';ensure($operations->mail()==='render:tenancy/offer-operation'&&$GLOBALS['render'][1]['forms']===[],'Existing clarification result view lost or plain composer exposed');$_SERVER['REQUEST_METHOD']='POST';$operations->mail();ensure(http_response_code()===422,'Result URL bypassed composed mail');unset($_GET['result'],$_GET['follow_up']);
 $_SERVER['REQUEST_METHOD']='GET';$_GET=['id'=>'42','tenant'=>'7','result_delivery'=>'501','result'=>'failed'];
 ensure($operations->mail()==='render:tenancy/offer-operation'&&$GLOBALS['result_args']===[11,7,42,501]&&$GLOBALS['render'][1]['deliveryResult']==='sent'&&$GLOBALS['render'][1]['deliveryFeedback']['pdf_archive_error']===1,'Persisted result not passed to unchanged clarification view');
 foreach(['0','-1','bad',[]]as$v){$_GET['result_delivery']=$v;http_response_code(200);$operations->mail();ensure(http_response_code()===422,'Invalid result delivery accepted');}
 $_GET['result_delivery']='501';$GLOBALS['deny_result']=true;http_response_code(200);$operations->mail();ensure(http_response_code()===403,'Result read bypassed authority');unset($GLOBALS['deny_result']);
 $_SERVER['REQUEST_METHOD']='POST';$_POST=App\Tenancy\PermissionFormContext::sign(['actor'=>11,'tenant'=>7,'subject'=>42,'type'=>'offer_delivery_reconciliation','delivery'=>501,'resolution'=>'confirmed_sent','workspace'=>'workspace','request'=>str_repeat('c',32)],$_SESSION['tenant_permission_form_key'])+['reconciliation_reason'=>'Synthetic evidence'];
 try{$operations->reconcile();throw new RuntimeException('Missing clarification redirect');}catch(App\Http\Controller\CapturedRedirect $r){parse_str(parse_url($r->url,PHP_URL_QUERY),$q);ensure($r->status===303&&$q['result_delivery']==='501'&&$q['result']==='sent'&&$q['follow_up']==='none','Clarification redirect lost exact attempt or existing outcome');}
 unset($_GET['result_delivery'],$_GET['result']);
 App\Tenancy\OfferReadMode::$enabled=false;$_SERVER['REQUEST_METHOD']='POST';$_POST=['old'=>'open legacy form'];
 ob_start();$router->dispatch('POST','/system/offers/send-mail');ob_end_clean();ensure(!empty($GLOBALS['legacy']),'Disabled mode changed legacy open-form route');
 http_response_code(200);ensure($controller->mail()===''&&http_response_code()===404,'Direct inactive controller exposed');
 echo "PASS: real route/controller GET/POST, full existing view, 303, legacy dispatch, submitted fields, CSRF/login/RBAC/view-as, signed context, unavailable state and method/input rejection.\n";
}
