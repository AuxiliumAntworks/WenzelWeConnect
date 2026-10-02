<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {static function requireLogin():void{} static function requirePermission(string $p):void{} static function can(string $p):bool{return true;} static function isViewAsActive():bool{return false;} static function isImpersonating():bool{return false;}}}
namespace App\Core {final class Database {static function pdo():\PDO{return new \PDO('sqlite::memory:');}}}
namespace App\Http {final class SystemUrl {static function canonical(string $url):string{$GLOBALS['redirect']=$url;return $url;}}}
namespace App\Tenancy {
 final class TenantTenderMode {static function enabled():bool{return true;}}
 final class TenantCustomerRelation {static function tenderContext(\PDO $p):array{return ['actor'=>1,'tenant'=>1,'workspace'=>1];}}
 final class PermissionFormContext {static function verify(mixed ...$args):array{return ['type'=>'tender_write','tenant'=>1,'subject'=>$GLOBALS['action']==='create'?0:138,'expected'=>'synthetic','request'=>'synthetic','workspace'=>1];}}
 class PermissionConflict extends \DomainException {}
 final class TenantTenderWorkspace {
  const FIELDS=['status_code','title'];
  function __construct(mixed ...$args){} function requireWrite(mixed ...$args):void{} function allowed(mixed ...$args):bool{return true;}
  function statuses(mixed ...$args):array{return ['draft'=>'Entwurf','not_offered'=>'Nicht angeboten'];}
  function find(mixed ...$args):array{return ['id'=>138,'status_code'=>'draft','customer_id'=>1];}
  static function workflowLocked(string $status):bool{return false;}
  function save(mixed ...$args):int{$GLOBALS['saved']=$args;return 138;}
 }
 final class TenantTenderSubmissionPreference {const FIELDS=['submission_type','submission_email'];}
 final class TenantTenderPortalLink {const FIELDS=['tender_link'];}
}
namespace {
 function csrf_check():void{} function e(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
 if(isset($argv[1])){
  require dirname(__DIR__).'/app/Http/Controller/AbstractController.php';
  require dirname(__DIR__).'/app/Http/Controller/TenantTenderController.php';
  [$action,$mode]=explode(':',$argv[1]);$GLOBALS['action']=$action;
  $_GET=['id'=>'138','tenant'=>'1'];$_SERVER['REQUEST_METHOD']='POST';$_SESSION=['tenant_permission_form_key'=>'synthetic'];
  $_POST=['context'=>'signed','signature'=>'signed','customer_id'=>'1','title'=>'Synthetic','status_code'=>'not_offered'];
  if($mode==='reason')$_POST['reason']='Keine passende Kapazität.';
  if($mode==='array')$_POST['reason']=['invalid'];
  if($mode==='extra')$_POST['unexpected']='invalid';
  if($mode==='submission')$_POST+=['reason'=>'Keine Kapazität.','submission_type'=>'mail','submission_email'=>'synthetic@example.invalid'];
  register_shutdown_function(static function(){echo "\nSTATE=".json_encode(['status'=>http_response_code()?:200,'saved'=>$GLOBALS['saved']??null],JSON_THROW_ON_ERROR);});
  echo (new App\Http\Controller\TenantTenderController())->{$action}();exit;
 }
 foreach(['create','edit'] as $action)foreach(['reason','omitted','array','extra','submission'] as $mode){
  $p=proc_open([PHP_BINARY,__FILE__,$action.':'.$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$code=proc_close($p);
  if($code!==0||$err!=='')throw new RuntimeException($action.':'.$mode.': '.$err.' '.$out);
  [, $json]=explode("\nSTATE=",$out);$state=json_decode($json,true,512,JSON_THROW_ON_ERROR);
  if(in_array($mode,['array','extra'],true)){if($state['status']!==422||$state['saved']!==null)throw new RuntimeException('Malformed input accepted');continue;}
  if($state['status']!==303)throw new RuntimeException('Reason field rejected by POST allowlist');
  $expected=['reason'=>'Keine passende Kapazität.','omitted'=>'','submission'=>'Keine Kapazität.'][$mode];
  if(($state['saved']['statusReason']??null)!==$expected)throw new RuntimeException('Reason not forwarded to service');
  if($mode==='submission'&&($state['saved'][12]['submission_type']??null)!=='mail')throw new RuntimeException('Parallel submission input not forwarded');
 }
 echo "Status reason controller: create/edit POST allowlist, reason forwarding, old forms, malformed input and submission preference compatibility passed.\n";
}
