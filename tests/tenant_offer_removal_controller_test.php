<?php
declare(strict_types=1);
namespace App\Core {final class Database {static function pdo():\PDO{return new class extends \PDO {function __construct(){}};}}}
namespace App\Auth {final class Auth {
 static function requireLogin():void{$GLOBALS['login']=true;}static function user():array{return ['id'=>$GLOBALS['case']==='actor'?2:1];}
 static function isViewAsActive():bool{return $GLOBALS['case']==='viewas';}static function isImpersonating():bool{return $GLOBALS['case']==='impersonate';}
}}
namespace App\Http {
 final class OfferModuleAccess {static function requireReady():void{$GLOBALS['module']=true;}}
 final class OfferBlockPrerequisites {static function requireBlocks(?\PDO $pdo=null):void{$GLOBALS['blocks']=true;}static function requireEditor(?\PDO $pdo=null):void{$GLOBALS['editor']=true;}}
 final class SystemUrl {static function canonical(string $url):string{$GLOBALS['redirect']=$url;return $url;}}
}
namespace App\Tenancy {
 final class OfferReadMode {static function enabled():bool{return $GLOBALS['case']!=='disabled';}}
 final class TenantCustomerRelation {static function context(\PDO $pdo,?int $tenant=null,?string $workspace=null):array{
  if($tenant===null){if($GLOBALS['case']==='unsigned_workspace')throw new PermissionConflict('Arbeitsmandant nicht verfügbar.');return ['tenant'=>$GLOBALS['case']==='browser'?1:2,'actor'=>1,'workspace'=>'workspace'];}
  if($tenant!==($GLOBALS['case']==='browser'?1:2)||$workspace!==($GLOBALS['case']==='browser'?'synthetic-workspace':'workspace')||$GLOBALS['case']==='workspace_changed')throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');return ['tenant'=>$tenant,'actor'=>1,'workspace'=>$workspace];
 }}
 final class TenantOfferBlockRemovalRefresh {function __construct(\PDO $pdo){}function authorize(int ...$args):void{
  $GLOBALS['refreshed']=$args;
  if(in_array($GLOBALS['case'],['unsigned_reader','unsigned_account','unsigned_foreign','unsigned_locked','unsigned_revoked'],true))throw new \DomainException('Ansicht nicht zulässig.');
 }}
 final class TenantOfferBlockRemoval {function __construct(\PDO $pdo){}function remove(mixed ...$args):array{
  $GLOBALS['called']=$args;$GLOBALS['audit_uri']=$_SERVER['REQUEST_URI']??'';
  if(in_array($GLOBALS['case'],['reader','account','foreign','locked','stale','revoked'],true))throw new \DomainException('Änderung nicht zulässig.');
  if($GLOBALS['case']==='unexpected')throw new \RuntimeException('synthetic');
  $GLOBALS['saved']=true;return $GLOBALS['case']==='managed'?['action'=>'group_dialog','group_id'=>4]:['action'=>'removed','instance_id'=>4];
 }}
}
namespace {
 spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\')){$f=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($f))require $f;}});
 require dirname(__DIR__).'/app/Helpers/helpers.php';
 function page_back_action(string $url,mixed ...$args):void{$GLOBALS['back']=$url;}function page_start(mixed ...$args):void{}function page_end():void{}
 if(isset($argv[1])){
  $case=$GLOBALS['case']=$argv[1];$_SESSION=['tenant_permission_form_key'=>str_repeat('k',64)];$_SERVER=['REQUEST_METHOD'=>'GET','REMOTE_ADDR'=>'192.0.2.42','HTTP_USER_AGENT'=>'Synthetic'];
  $signed=App\Tenancy\TenantOfferBlockRemovalLink::sign(1,2,3,4,'workspace',str_repeat('a',64),str_repeat('k',64));
  $_GET=['offer_id'=>'3','id'=>'4','tenant'=>'2','tenant_context'=>$signed['context'],'tenant_signature'=>$signed['signature']];
  if($case==='browser')$_GET=json_decode($argv[2],true,512,JSON_THROW_ON_ERROR);
  if(in_array($case,['offer_id','id','tenant'],true))$_GET[$case]='9';
  if($case==='signature')$_GET['tenant_signature']='bad';
  if($case==='array')$_GET['id']=['4'];
  if($case==='partial')unset($_GET['tenant_signature']);
  if(str_starts_with($case,'unsigned')){unset($_GET['tenant_context'],$_GET['tenant_signature'],$_GET['tenant']);}
  if($case==='unsigned_confirm')$_GET['confirm_sent_block_edit']='1';
  if($case==='unsigned_zero')$_GET['id']='0';
  if($case==='unsigned_leading')$_GET['id']='04';
  if($case==='unsigned_overflow')$_GET['id']='999999999999999999999999';
  if($case==='unsigned_missing')unset($_GET['offer_id']);
  if($case==='unsigned_array')$_GET['offer_id']=['3'];
  if($case==='partial_context')unset($_GET['tenant_context']);
  if($case==='empty_signatures')$_GET['tenant_context']=$_GET['tenant_signature']='';
  if($case==='other_session')$_SESSION['tenant_permission_form_key']=str_repeat('z',64);
  if($case==='no_key')unset($_SESSION['tenant_permission_form_key']);
  if(in_array($case,['POST','HEAD'],true))$_SERVER['REQUEST_METHOD']=$case;
  if($case==='prefetch')$_SERVER['HTTP_SEC_PURPOSE']='prefetch;prerender';
  if($case==='prefetch_old')$_SERVER['HTTP_PURPOSE']='prefetch';
  ob_start();register_shutdown_function(static function(){echo json_encode(['status'=>http_response_code()?:200,'html'=>ob_get_clean(),'called'=>$GLOBALS['called']??null,'refreshed'=>$GLOBALS['refreshed']??null,'saved'=>$GLOBALS['saved']??false,'redirect'=>$GLOBALS['redirect']??null,'back'=>$GLOBALS['back']??null,'audit_uri'=>$GLOBALS['audit_uri']??null,'login'=>$GLOBALS['login']??false,'module'=>$GLOBALS['module']??false,'blocks'=>$GLOBALS['blocks']??false,'editor'=>$GLOBALS['editor']??false],JSON_THROW_ON_ERROR);});
  echo (new App\Http\Controller\TenantOfferBlockRemovalController())->remove();exit;
 }
 $cases=['unsigned_confirm','unsigned_workspace','unsigned_reader','unsigned_account','unsigned_foreign','unsigned_locked','unsigned_revoked','unsigned_zero','unsigned_leading','unsigned_overflow','unsigned_missing','unsigned_array','partial_context','empty_signatures','success','managed','actor','workspace_changed','offer_id','id','tenant','signature','array','partial','unsigned','other_session','no_key','POST','HEAD','prefetch','prefetch_old','viewas','impersonate','disabled','reader','account','foreign','locked','stale','revoked','unexpected'];
 foreach($cases as $case){
  $p=proc_open([PHP_BINARY,__FILE__,$case],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$exit=proc_close($p);if($exit!==0||($err!==''&&$case!=='unexpected'))throw new RuntimeException($case.': '.$out.$err);$r=json_decode($out,true,512,JSON_THROW_ON_ERROR);
  if(!$r['login'])throw new RuntimeException('Login missing');
  if(in_array($case,['success','managed'],true)){
   if($r['audit_uri']!=='/system/offers/remove-block?offer_id=3&id=4&tenant=2')throw new RuntimeException('Signed token retained in audit URI');
   if(!$r['saved']||$r['status']!==303||!$r['module']||!$r['blocks']||!$r['editor']||$r['called']!==[1,2,3,str_repeat('a',64),4,'192.0.2.42','Synthetic'])throw new RuntimeException('Wrong dispatch '.$case);
   $expected=$case==='managed'?'/system/offers/service-groups?offer_id=3&action=delete&group_id=4&tenant=2':'/system/offers/show?tenant=2&id=3&saved=1#offer-blocks';if($r['redirect']!==$expected)throw new RuntimeException('Wrong redirect');
  }elseif(in_array($case,['unsigned','unsigned_confirm'],true)){
   if($r['saved']||$r['called']!==null||$r['refreshed']!==[1,2,3,4]||$r['status']!==303||$r['redirect']!=='/system/offers/show?tenant=2&id=3&remove_link_refreshed=1'.($case==='unsigned_confirm'?'&confirm_sent_block_edit=1':'').'#offer-blocks')throw new RuntimeException('Unsafe old-link refresh');
  }else{
   if(in_array($case,['partial','partial_context','empty_signatures','signature'],true)&&$r['refreshed']!==null)throw new RuntimeException('Invalid signature downgraded');
   if($r['saved']||$r['redirect']!==null||$r['status']<400||!$r['back'])throw new RuntimeException('Wrong denial '.$case);
   if(!in_array($case,['reader','account','foreign','locked','stale','revoked','unexpected'],true)&&$r['called']!==null)throw new RuntimeException('Unverified write '.$case);
  }
 }
 echo count($cases)." removal controller cases: request/signature/session/workspace gates, exact original revision, preserved dialog/success targets and failed-write responses passed.\n";
}
