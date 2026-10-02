<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  static function requireLogin():void{} static function requirePermission(string $p):void{}
  static function can(string $p):bool{return $GLOBALS['mode']!=='reader';}
  static function isViewAsActive():bool{return $GLOBALS['mode']==='view_as';}
  static function isImpersonating():bool{return false;}
 }
}
namespace App\Core {final class Database {static function pdo():\PDO{return new \PDO('sqlite::memory:');}}}
namespace App\Http {final class SystemUrl {static function canonical(string $url):string{$GLOBALS['redirect']=$url;return $url;}}}
namespace App\Tenancy {
 final class TenantTenderMode {static function enabled():bool{return true;}}
 final class TenantCustomerRelation {static function tenderContext(\PDO $p):array{return ['actor'=>1,'tenant'=>1,'workspace'=>1];}}
 final class PermissionFormContext {static function verify(mixed ...$args):array{
  $signed=['type'=>'tender_approval','tenant'=>1,'subject'=>138,'expected'=>str_repeat('a',64),'portal_expected'=>str_repeat('c',64),'request'=>str_repeat('b',32),'workspace'=>1,'operation'=>'save_portal'];
  if($GLOBALS['mode']==='tenant')$signed['tenant']=2;
  if($GLOBALS['mode']==='workspace')$signed['workspace']=2;
  if($GLOBALS['mode']==='subject')$signed['subject']=139;
  if($GLOBALS['mode']==='missing_version')unset($signed['portal_expected']);
  if($GLOBALS['mode']==='channel')$signed+=['round'=>2,'channel'=>'portal'];
  if($GLOBALS['mode']==='channel')$signed['operation']='submit';
  return $signed;
 }}
 class PermissionConflict extends \DomainException {}
 final class TenantTenderWorkspace {function __construct(mixed ...$args){} function requireWrite(mixed ...$args):void{}}
 final class TenantTenderRequests {function __construct(mixed ...$args){} static function hasOriginalDocuments(array $docs):bool{return false;} function requireOriginalDocuments(mixed ...$args):void{if($GLOBALS['mode']!=='channel')throw new \RuntimeException('Portal save must not depend on original documents');}}
 final class TenantTenderDocuments {function __construct(mixed ...$args){} function authorize(mixed ...$args):array{return ['id'=>138,'status_code'=>'approval'];} function listing(mixed ...$args):array{return [];}}
 final class TenantTenderApproval {function __construct(mixed ...$args){}}
 final class TenantTenderCorrection {function __construct(mixed ...$args){}}
 final class TenantTenderArchive {function __construct(mixed ...$args){}}
 class TenantTenderSubmission {function __construct(mixed ...$args){} function allowed(mixed ...$args):bool{return true;} function record(mixed ...$args):int{$GLOBALS['record']=$args;return 1;}}
 final class TenantTenderResult extends TenantTenderSubmission {}
 final class TenantTenderSubmissionPortal {function __construct(mixed ...$args){} function save(mixed ...$args):int{$GLOBALS['saved']=$args;return 7;}}
}
namespace {
 function csrf_check():void{if($GLOBALS['mode']==='csrf')throw new \DomainException('CSRF');}
 function e(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
 if(isset($argv[1])){
  $GLOBALS['mode']=$argv[1];
  foreach(['app/Views/ViewRenderer.php','app/Http/Controller/AbstractController.php','app/Views/TenderGuide.php','app/Http/Controller/TenantTenderApprovalController.php'] as $path)require dirname(__DIR__).'/'.$path;
  $_GET=['id'=>'138','tenant'=>'1','guide'=>'7'];$_SERVER['REQUEST_METHOD']='POST';$_SESSION=['tenant_permission_form_key'=>'synthetic'];
  $_POST=['context'=>'signed','signature'=>'signed','tender_link'=>'https://example.invalid/specific','portal_username'=>'synthetic','portal_password'=>'synthetic-only','channel'=>'email','submission_note'=>'','submitted_at'=>'2026-10-02T08:00'];
  register_shutdown_function(static function(){echo "\nSTATE=".json_encode(['status'=>http_response_code()?:200,'redirect'=>$GLOBALS['redirect']??null,'saved'=>isset($GLOBALS['saved'])?array_slice($GLOBALS['saved'],0,5):null,'channel'=>$GLOBALS['record'][6]??null],JSON_THROW_ON_ERROR);});
  echo (new App\Http\Controller\TenantTenderApprovalController())->index();exit;
 }
 foreach(['valid','reader','view_as','tenant','workspace','subject','missing_version','csrf'] as $mode){
  $p=proc_open([PHP_BINARY,__FILE__,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$code=proc_close($p);
  if($code!==0||$err!==''||str_contains($out,'synthetic-only'))throw new \RuntimeException($mode.': '.$err.' '.$out);
  [, $json]=explode("\nSTATE=",$out);$state=json_decode($json,true,512,JSON_THROW_ON_ERROR);
  if($mode==='valid'){
   if($state['status']!==303||$state['saved']!==[1,1,138,str_repeat('c',64),str_repeat('b',32)]||!str_ends_with($state['redirect'],'#tender-submission-portal'))throw new \RuntimeException('Signed save or portal return lost');
  }elseif($mode==='channel'){
   if($state['channel']!=='portal')throw new \RuntimeException('Manipulated channel accepted');
  }elseif($state['saved']!==null||!in_array($state['status'],[403,409],true))throw new \RuntimeException('Rejected form was saved: '.$mode);
 }
 echo "Portal controller: signed actor/tenant/tender/version, CSRF, read-only views, workspace changes, portal redirect passed.\n";
}
