<?php
declare(strict_types=1);
namespace App\Core {final class Database {public static function pdo():\PDO{return new class extends \PDO{public function __construct(){}};}}final class PageRuntime{public static function markNewStructure():void{}}}
namespace App\Auth {final class Auth {
 public static function requireLogin():void{if($GLOBALS['scenario']==='login')throw new \RuntimeException('login denied');}
 public static function requirePermission(string $p):void{if($GLOBALS['scenario']===$p)throw new \RuntimeException('permission denied');}
 public static function isViewAsActive():bool{return $GLOBALS['scenario']==='viewas';}
 public static function isImpersonating():bool{return $GLOBALS['scenario']==='impersonation';}
}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void{if($GLOBALS['scenario']==='module')throw new \RuntimeException('module disabled');}}
final class TenantTenderRouteBoundary {public static function enforce(string $path,bool $ready):bool{return true;}}}
namespace App\Services {
 final class LeadSchemaService{public static function ensure(\PDO $p):void{}}
 final class LeadMailImportSchemaService{public static function ensure(\PDO $p):void{}}
 final class M365ConnectionSchemaService{public static function ensure(\PDO $p):void{}}
 final class M365SelectionService{public static function selection(...$args):array{return $GLOBALS['listing_selection'];}}
 final class WeMailListingService{public static function pageData(\PDO $p,int $actor,array $selection,string $q,bool $attachments,array $pagination,bool $wemail,bool $offer,bool $refresh):array{
  $GLOBALS['listed']=true;if($GLOBALS['scenario']==='listing_changed')$GLOBALS['source_changed']=true;
  return ['selection'=>$selection,'folderId'=>$selection['folder_id'],'rows'=>[['id'=>'message','subject'=>'Synthetic']], 'error'=>'','connected'=>true,'folders'=>[],'folderName'=>'Inbox','hasNextPage'=>false,'pagination'=>$pagination,'existing'=>[]];
 }}

 final class M365ConnectionTokenService{public static function pinned(...$args):string{$GLOBALS['token_calls']=($GLOBALS['token_calls']??0)+1;return 'synthetic';}}
 final class M365MailboxService{public static function messageUrl(array $m,string $id):string{return 'https://example.invalid/messages/'.rawurlencode($id);}}
 final class GraphClient{public static function request(...$args):array{$GLOBALS['graph_calls']=($GLOBALS['graph_calls']??0)+1;return ['id'=>'message','subject'=>'Preserved'];}}
}
namespace App\Tenancy {
 final class TenantCustomerDocumentMode{public static function selected():bool{return false;}}
 final class OfferReadMode{public static function enabled():bool{return !str_starts_with($GLOBALS['scenario'],'legacy');}}
 final class TenantCustomerRelation{public static function context(\PDO $p,?int $tenant=null,?string $workspace=null):array{if($GLOBALS['scenario']==='workspace'||($tenant!==null&&($tenant!==2||$workspace!=='revision')))throw new PermissionConflict('Arbeitsmandant wurde gewechselt.');return ['actor'=>7,'tenant'=>2,'workspace'=>'revision'];}}
 final class TenantOfferAccess{public function __construct(\PDO $p){}public function offer(...$args):array{if($GLOBALS['scenario']==='denied')throw new \DomainException('Denied');return ['id'=>12];}}
 final class TenantOfferSourceMailImport{
  public function __construct(\PDO $p,string $root){}
  public function source(int $a,int $t,int $o,int $c,int $m):array {if($GLOBALS['scenario']==='denied')throw new \DomainException('Quelle gesperrt.');return ['identity'=>['actor'=>$a,'tenant'=>$t,'offer'=>$o,'connection'=>$c,'mailbox'=>$m,'provider_tenant'=>'provider','provider_user'=>empty($GLOBALS['source_changed'])?'user':'changed'],'mailbox'=>['id'=>$m]];}
  public static function fingerprint(array $s,string $m):string{return hash('sha256',json_encode([$s['identity'],$m]));}
  public function attach(int $a,int $t,int $o,int $c,int $m,string $message,string $expected,string $request,?string $ip,?string $ua):array{
   $GLOBALS['bound']=[$a,$t,$o,$c,$m,$message];if($GLOBALS['scenario']==='sql')throw new \RuntimeException('secret SQL');return ['id'=>123];
  }
 }
}
namespace App\Http\Controller {
 final class RedirectCaptured extends \RuntimeException{}
 abstract class AbstractController{protected function redirect(string $u,int $s=302):never{$GLOBALS['redirect']=$u;throw new RedirectCaptured();}protected function render(string $view,array $data=[]):string{return $view.':'.json_encode($data);}}
 final class OfferController{public function sourceMailAttach():void{$GLOBALS['legacy']=true;}}
}
namespace {
 function csrf_check():void{$GLOBALS['csrf']=true;if($GLOBALS['scenario']==='csrf')throw new RuntimeException('csrf denied');}
 function current_user_id():int{return 7;}
 function require_login():void{App\Auth\Auth::requireLogin();}
 function e(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES);}
 function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
 foreach(['PermissionConflict','PermissionFormContext','TenantOfferSourceMailForm']as$c)require dirname(__DIR__).'/app/Tenancy/'.$c.'.php';
 require dirname(__DIR__).'/app/Http/Router.php';require dirname(__DIR__).'/app/Http/TenantOfferRouteBoundary.php';require dirname(__DIR__).'/app/Http/TenantAreaBoundary.php';if(!class_exists(\App\Tenancy\TenantRequestContext::class))require dirname(__DIR__).'/app/Tenancy/TenantRequestContext.php';require dirname(__DIR__).'/app/Http/Controller/TenantOfferSourceMailImportController.php';
 $router=require dirname(__DIR__).'/app/Http/routes.php';$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
 foreach(['GET','POST']as$method){$r=$routes[$method]['/system/offers/source-mail-attach'];if($r['handler']!==[App\Http\Controller\TenantOfferSourceMailImportController::class,'attach']||$r['access']!=='offers.edit'||!$r['tenantReady'])throw new RuntimeException('Wrong route');}
 $checks=[];
 foreach(['legacy_get','legacy_post','get','denied','post','tamper','unsigned','workspace','viewas','impersonation','csrf','login','offers.edit','module','sql']as$scenario){
  $GLOBALS['scenario']=$scenario;unset($GLOBALS['bound'],$GLOBALS['redirect'],$GLOBALS['legacy'],$GLOBALS['csrf']);
  $_SESSION=['tenant_permission_form_key'=>str_repeat('s',40)];$_GET=['offer_id'=>'12','connection_id'=>'34','mailbox_id'=>'56','mail_message_id'=>'message','folder_id'=>'folder'];
  $source=['identity'=>['actor'=>7,'tenant'=>2,'offer'=>12,'connection'=>34,'mailbox'=>56]];
  $_POST=$_GET+App\Tenancy\TenantOfferSourceMailForm::sign(['actor'=>7,'tenant'=>2,'workspace'=>'revision'],$source,'message','folder',$_SESSION['tenant_permission_form_key']);
  if($scenario==='tamper')$_POST['mailbox_id']='57';if($scenario==='unsigned')unset($_POST['context']);
  $_SERVER['REQUEST_METHOD']=in_array($scenario,['legacy_get','get','denied'],true)?'GET':'POST';
  ob_start();try{$router->dispatch($_SERVER['REQUEST_METHOD'],'/system/offers/source-mail-attach');}catch(App\Http\Controller\RedirectCaptured){}catch(RuntimeException $e){if(!in_array($scenario,['login','offers.edit','module'],true))throw $e;}$html=ob_get_clean();
  if($scenario==='legacy_get'){if(empty($GLOBALS['legacy']))throw new RuntimeException('Legacy GET lost');}
  elseif($scenario==='get'){
   if(isset($GLOBALS['bound'])||count($_SESSION['tenant_source_mail_resume']??[])!==1)throw new RuntimeException('Old GET wrote data or lost draft');
   parse_str(parse_url($GLOBALS['redirect'],PHP_URL_QUERY),$query);$draft=$_SESSION['tenant_source_mail_resume'][$query['source_mail_resume']];
   if($draft['mail_message_id']!=='message'||$draft['workspace']!=='revision'||$query['tenant']!=='2'||$query['folder_id']!=='folder')throw new RuntimeException('Resume lost original choice');
  }elseif($scenario==='post'){
   if(($GLOBALS['bound']??[])!==[7,2,12,34,56,'message']||empty($GLOBALS['csrf'])||($GLOBALS['redirect']??'')!=='/system/offers/documents?tenant=2&id=12&mail_saved=1')throw new RuntimeException('Signed POST binding lost');
  }else{if($scenario!=='sql'&&isset($GLOBALS['bound']))throw new RuntimeException('Invalid request wrote');if(isset($GLOBALS['legacy'])||isset($GLOBALS['redirect'])||str_contains($html,'secret'))throw new RuntimeException('Unsafe fallback or error');}
  $checks[]=$scenario;
 }
 require dirname(__DIR__).'/app/Tenancy/TenantOfferSourceMailPage.php';
 $GLOBALS['scenario']='post';
 $selection=['connection_id'=>34,'mailbox_id'=>56,'folder_id'=>'folder','mailbox'=>['id'=>56]];
 $prepare=static function(?array $resume=null)use($selection):App\Tenancy\TenantOfferSourceMailPage{
  $_SESSION=['tenant_permission_form_key'=>str_repeat('s',40)];$_GET=['offer_id'=>'12','connection_id'=>'34','mailbox_id'=>'56','folder_id'=>'folder'];
  if($resume!==null){$_GET['source_mail_resume']='key';$_SESSION['tenant_source_mail_resume']['key']=$resume;}
  $page=new App\Tenancy\TenantOfferSourceMailPage(App\Core\Database::pdo());$page->prepare($_GET,$_SESSION);$page->bind($selection,$_GET);return $page;
 };
 $rows=[['id'=>'message','subject'=>'Present']];
 $page=$prepare();$result=$page->complete($selection,$rows,'',$_SESSION);
 if($result['rows']!==$rows||count($result['tenantSourceMail']['forms'])!==1||$result['tenantSourceMail']['notice']!=='')throw new RuntimeException('Normal page changed');$checks[]='page existing rows and signed action';
 $page=$prepare();$result=$page->complete($selection,$rows,'Microsoft unavailable',$_SESSION);
 if($result['tenantSourceMail']['forms']!==[])throw new RuntimeException('Failed listing authorized action');$checks[]='no writable form for failed listing';
 $resume=['actor'=>7,'tenant'=>2,'workspace'=>'revision','offer_id'=>12,'connection_id'=>34,'mailbox_id'=>56,'folder_id'=>'folder','mail_message_id'=>'message','expires'=>time()+3600];
 $GLOBALS['graph_calls']=0;$page=$prepare($resume);$result=$page->complete($selection,$rows,'',$_SESSION);
 if($GLOBALS['graph_calls']!==0||$result['tenantSourceMail']['selected']!=='message'||$result['tenantSourceMail']['notice']==='')throw new RuntimeException('Selected existing message lost');$checks[]='old choice retained with persistent notice';
 $page=$prepare($resume);$result=$page->complete($selection,[],'',$_SESSION);
 if($GLOBALS['graph_calls']!==1||$result['rows'][0]['id']!=='message'||count($result['tenantSourceMail']['forms'])!==1)throw new RuntimeException('Off-page old message lost');$checks[]='old off-page message loaded and bound for confirmation';
 $page=$prepare($resume);$denied=false;try{$page->complete(array_replace($selection,['folder_id'=>'another-folder']),$rows,'',$_SESSION);}catch(App\Tenancy\PermissionConflict){$denied=true;}if(!$denied)throw new RuntimeException('Old folder silently changed');$checks[]='old folder fallback denied';
 foreach(['actor'=>8,'tenant'=>9,'workspace'=>'changed','offer_id'=>13,'expires'=>time()-1]as$key=>$value){$bad=$resume;$bad[$key]=$value;$denied=false;try{$prepare($bad);}catch(App\Tenancy\PermissionConflict){$denied=true;}if(!$denied)throw new RuntimeException('Resume boundary '.$key);$checks[]='resume '.$key;}
 $page=$prepare();$denied=false;try{$page->bind(array_replace($selection,['mailbox_id'=>99]),$_GET);}catch(App\Tenancy\PermissionConflict){$denied=true;}if(!$denied)throw new RuntimeException('Mailbox fallback accepted');$checks[]='explicit mailbox fallback denied';
 $page=$prepare();$GLOBALS['source_changed']=true;$denied=false;try{$page->complete($selection,$rows,'',$_SESSION);}catch(App\Tenancy\PermissionConflict){$denied=true;}unset($GLOBALS['source_changed']);if(!$denied)throw new RuntimeException('Listing identity change accepted');$checks[]='identity change during listing denies signed forms';
 require dirname(__DIR__).'/app/Http/Controller/LeadMailInboxController.php';
 foreach(['listing','denied','listing_changed']as$scenario){
  $GLOBALS['scenario']=$scenario;unset($GLOBALS['listed'],$GLOBALS['source_changed']);$GLOBALS['listing_selection']=$selection;
  $_SESSION=['tenant_permission_form_key'=>str_repeat('s',40)];$_GET=['target'=>'offer_document','offer_id'=>'12','connection_id'=>'34','mailbox_id'=>'56','folder_id'=>'folder'];$_SERVER['REQUEST_URI']='/system/leads/mail-inbox';
  $html=(new App\Http\Controller\LeadMailInboxController())->index();
  if($scenario==='listing'){if(!str_starts_with($html,'mail/lead-inbox:')||!str_contains($html,'tenantSourceMail')||!str_contains($html,'signature'))throw new RuntimeException('Actual inbox index did not bind forms');}
  else {if(!str_starts_with($html,'offers/source-mail-error:'))throw new RuntimeException('Inbox failed to block changed source');if($scenario==='denied'&&!empty($GLOBALS['listed']))throw new RuntimeException('Denied offer reached listing');}
  $checks[]=$scenario;
 }
 echo json_encode(['count'=>count($checks),'passed'=>$checks,'actual_router_dispatch'=>true,'auth_and_storage_are_test_doubles'=>true],JSON_PRETTY_PRINT)."\n";
}
