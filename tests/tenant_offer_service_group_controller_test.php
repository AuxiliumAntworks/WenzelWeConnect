<?php
declare(strict_types=1);
namespace App\Core {final class Database {static function pdo():\PDO{return new class extends \PDO {function __construct(){}};}}}
namespace App\Auth {final class Auth {
 static function requireLogin():void{} static function user():array{return ['id'=>($GLOBALS['scenario_mode']==='actor'?2:1)];}
 static function isViewAsActive():bool{return $GLOBALS['scenario_mode']==='viewas';} static function isImpersonating():bool{return $GLOBALS['scenario_mode']==='impersonate';}
}}
namespace App\Http {final class OfferModuleAccess {static function requireReady():void{$GLOBALS['module_checked']=true;}}
 final class SystemUrl {static function canonical(string $url):string{$GLOBALS['redirect']=$url;return $url;}}}
namespace App\Tenancy {
 final class OfferReadMode {static function enabled():bool{return $GLOBALS['scenario_mode']!=='disabled';}}
 final class TenantCustomerRelation {
 static function context(\PDO $pdo,?int $signedTenant=null,?string $expectedWorkspace=null,bool $requireExplicitTenant=false):array {
  if($signedTenant!==null && ($signedTenant!==1||$expectedWorkspace!=='workspace-current'))throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
  if($signedTenant===null && (($requireExplicitTenant && ($_GET['tenant']??null)!=='1') || (!$requireExplicitTenant && ($_GET['tenant']??'1')!=='1')))throw new \RuntimeException('Bitte den passenden Arbeitsmandanten wählen.',403);
  return ['actor'=>1,'tenant'=>1,'workspace'=>'workspace-current'];
 }}
 final class TenantOfferServiceGroupForm {
 function __construct(\PDO $pdo){}
 function read(int $actor,int $tenant,int $id,string $action,array $input):array {
  $GLOBALS['reads']=($GLOBALS['reads']??0)+1;
  if(in_array($GLOBALS['scenario_mode'],['reader','locked_account','foreign'],true)||($GLOBALS['scenario_mode']==='revoked'&&$GLOBALS['reads']>1))throw new \DomainException('Angebot nicht verfügbar.');
  if($GLOBALS['scenario_mode']==='lock')throw new PermissionConflict('Das Angebot ist für die Bearbeitung gesperrt.');
  return ['offer'=>['offer_number'=>'SYNTHETIC'],'offerId'=>$id,'action'=>$action,'revision'=>str_repeat('b',64),'groups'=>[],'rows'=>[],'id'=>(int)($input['group_id']??0),'blockId'=>(int)($input['block_id']??0),'affected'=>[],'block'=>null,'legacyGroups'=>[],'catalog'=>[]];
 }}
}
namespace App\Services {final class OfferServiceGroupPolicy {const KINDS=['sea'=>'Seefracht'];static function ready(\PDO $pdo):bool{return $GLOBALS['scenario_mode']!=='feature_off';}}
final class OfferServiceGroupService {
 function __construct(\PDO $pdo){}
 function mutateForTenant(mixed ...$args):array {
  if(in_array($GLOBALS['scenario_mode'],['stale','revoked','restore_fail'],true))throw new \DomainException('Das Angebot wurde inzwischen geändert. Bitte neu laden; Ihre Änderung wurde nicht ausgeführt.');
  if($GLOBALS['scenario_mode']==='unexpected')throw new \RuntimeException('synthetic internal failure');
  $GLOBALS['saved']=$args;return [];
 }
}}
namespace {
 spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$f=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($f))require $f;}});
 require dirname(__DIR__).'/app/Helpers/helpers.php';
 function csrf_check():void{$GLOBALS['csrf_checked']=true;if($GLOBALS['scenario_mode']==='csrf')throw new DomainException('CSRF rejected');}
 function page_start(mixed ...$args):void{} function page_end():void{} function page_back_action(string $url,mixed ...$args):void{$GLOBALS['back']=$url;}
 if(isset($argv[1])) {
  $scenario=$argv[1];$GLOBALS['scenario_mode']=preg_replace('/^(legacy|expired)_/', '', $scenario);$_SESSION=['tenant_permission_form_key'=>str_repeat('k',64)];
  $_SERVER['REQUEST_METHOD']=str_starts_with($scenario,'get')?'GET':'POST';$_GET=['offer_id'=>'9','tenant'=>$scenario==='get_wrongtenant'?'2':'1'];
  $context=['type'=>'offer_service_groups','actor'=>1,'tenant'=>1,'subject'=>9,'workspace'=>'workspace-current','expected'=>str_repeat('a',64)];
  if($scenario==='workspace')$context['workspace']='old-workspace';
  if($scenario==='tenant')$context['tenant']=2;
  if($scenario==='type')$context['type']='offer_status';
  if($scenario==='expiry'||str_starts_with($scenario,'expired_'))$context['expires']=time()-1;
  if($scenario==='subject_type')$context['subject']='9';
  $secret=$scenario==='emptysecret'?'':$_SESSION['tenant_permission_form_key'];
  $signed=App\Tenancy\PermissionFormContext::sign($context,$secret);
  $_POST=['tenant_context'=>$signed['context'],'tenant_signature'=>$signed['signature'],'offer_id'=>'9','revision'=>str_repeat('a',64),'action'=>str_starts_with($scenario,'action_')?substr($scenario,7):'create','kind'=>'sea','title'=>'Eigene Bezeichnung & <bleibt erhalten>'];
  if(str_starts_with($scenario,'legacy_')){unset($_POST['tenant_context'],$_POST['tenant_signature'],$_SESSION['tenant_permission_form_key']);}
  if($scenario==='legacy_bad_id')$_POST['offer_id']='09';
  if($scenario==='legacy_no_revision')unset($_POST['revision']);
  if($scenario==='legacy_bad_revision')$_POST['revision']='';
  if($scenario==='legacy_wrong_workspace')$_GET['tenant']='2';
  if($scenario==='expired_signature')$_POST['tenant_signature']='bad';
  if($scenario==='expired_workspace'){$claims=$context;$claims['workspace']='old';$x=App\Tenancy\PermissionFormContext::sign($claims,$secret);$_POST['tenant_context']=$x['context'];$_POST['tenant_signature']=$x['signature'];}
  if($scenario==='signature')$_POST['tenant_signature']='bad';
  if($scenario==='subject')$_POST['offer_id']='10';
  if($scenario==='revision')$_POST['revision']=str_repeat('b',64);
  if($scenario==='array')$_POST['group_id']=['2'];
  if($scenario==='missing')unset($_POST['tenant_context']);
  if($scenario==='emptysecret')$_SESSION['tenant_permission_form_key']='';
  if($scenario==='other_session')$_SESSION['tenant_permission_form_key']=str_repeat('z',64);
  if($scenario==='get_nosecret')unset($_SESSION['tenant_permission_form_key']);
  if($scenario==='get_noexplicit')unset($_GET['tenant']);
  if($scenario==='restore_fail')$_POST['action']='restore';
  if($scenario==='bad_action')$_POST['action']='unknown';
  if($scenario==='get_bad_action')$_GET['action']='restore';
  if(in_array($scenario,['get_recovery','get_recovery_foreign','recovery_saved'],true)){
   $scope=App\Tenancy\TenantOfferServiceGroupDraft::scope($scenario==='get_recovery_foreign'?2:1,1,9,'workspace-current');
   $token=App\Tenancy\TenantOfferServiceGroupDraft::remember($_SESSION,$scope,['action'=>'create','kind'=>'sea','title'=>'Eigene Bezeichnung & <bleibt erhalten>']);
   if($scenario==='recovery_saved')$_POST['group_draft']=$token;else $_GET['group_draft']=$token;
  }
  ob_start();register_shutdown_function(static function(){echo json_encode(['status'=>http_response_code()?:200,'html'=>ob_get_clean(),'saved'=>$GLOBALS['saved']??null,'redirect'=>$GLOBALS['redirect']??null,'back'=>$GLOBALS['back']??null,'csrf'=>$GLOBALS['csrf_checked']??false,'reads'=>$GLOBALS['reads']??0,'drafts'=>$_SESSION['tenant_offer_group_drafts']??[]],JSON_THROW_ON_ERROR);});
  echo (new App\Http\Controller\TenantOfferServiceGroupController())->index();exit;
 }
 $success=['success','expiry','expired_success','legacy_success','recovery_saved',...array_map(fn($a)=>'action_'.$a,['create','assign','move_group','delete','restore','remove_legacy','template','load_block','move_arrow'])];
 $cases=[...$success,'get','get_nosecret','get_recovery','get_recovery_foreign','get_wrongtenant','get_noexplicit','get_bad_action','stale','revoked','restore_fail','unexpected','signature','actor','tenant','workspace','type','subject_type','subject','revision','array','missing','emptysecret','other_session','csrf','reader','locked_account','foreign','lock','viewas','impersonate','disabled','bad_action','feature_off','legacy_bad_id','legacy_no_revision','legacy_bad_revision','legacy_wrong_workspace',...array_map(fn($x)=>'legacy_'.$x,['stale','csrf','reader','foreign','locked_account','revoked','lock']),...array_map(fn($x)=>'expired_'.$x,['stale','signature','workspace','actor','reader','revoked','lock'])];
 foreach($cases as $scenario){
  $proc=proc_open([PHP_BINARY,__FILE__,$scenario],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$exit=proc_close($proc);
  if($exit!==0||($err!==''&&$scenario!=='unexpected'))throw new RuntimeException($scenario.': '.$out.' '.$err);
  $r=json_decode($out,true,512,JSON_THROW_ON_ERROR);
  if(in_array($scenario,$success,true)){
   if($r['status']!==303||$r['redirect']!=='/system/offers/show?tenant=1&id=9&saved=1#offer-blocks'||!$r['csrf']||array_slice($r['saved'],0,4)!==[1,1,9,str_repeat('a',64)])throw new RuntimeException('Bad save binding: '.$scenario);
  if($scenario==='recovery_saved'&&$r['drafts']!==[])throw new RuntimeException('Successful retry retained draft');
  }elseif(in_array($scenario,['get','get_nosecret','get_recovery','get_recovery_foreign','stale','legacy_stale','expired_stale','unexpected'],true)){
   $expected=match($scenario){'stale','legacy_stale','expired_stale'=>409,'unexpected'=>500,default=>200};
   if($r['status']!==$expected||!str_contains($r['html'],'name="tenant_context"')||$r['saved']!==null||!preg_match('~^/system/offers/show\?tenant=1&id=9(?:&group_draft=[a-f0-9]{64})?#offer-blocks$~',$r['back']))throw new RuntimeException('Bad dialog: '.$scenario);
   if(in_array($scenario,['stale','legacy_stale','expired_stale','unexpected'],true) && (!str_contains($r['html'],'value="Eigene Bezeichnung &amp; &lt;bleibt erhalten&gt;"') || count($r['drafts'])!==1))throw new RuntimeException('Failed input lost: '.$scenario);
   if($scenario==='get_recovery'&&!str_contains($r['html'],'value="Eigene Bezeichnung &amp; &lt;bleibt erhalten&gt;"'))throw new RuntimeException('GET recovery lost input');
   if($scenario==='get_recovery_foreign'&&str_contains($r['html'],'bleibt erhalten'))throw new RuntimeException('Foreign draft disclosed');
   if(str_contains($r['html'],'synthetic internal failure'))throw new RuntimeException('Internal error disclosure');
  }else{
   if($r['saved']!==null||!in_array($r['status'],[403,409],true)||str_contains($r['html'],'name="tenant_context"'))throw new RuntimeException('Rejected case exposed form: '.$scenario);
  }
 }
 echo 'Group controller: '.count($cases)." cases passed (nine actions, signed context, session/actor/tenant/workspace/version/type/expiry, CSRF, scalar inputs, locks, revocation, errors and 303 return).\n";
}
