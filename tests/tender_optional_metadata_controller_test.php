<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {static function requireLogin():void{} static function requirePermission(string $p):void{} static function can(string $p):bool{return true;} static function isViewAsActive():bool{return false;} static function isImpersonating():bool{return false;}}}
namespace App\Core {final class Database {static function pdo():\PDO{return new \PDO('sqlite::memory:');}}}
namespace App\Http {final class SystemUrl {static function canonical(string $url):string{$GLOBALS['redirect']=$url;return $url;}}}
namespace App\Tenancy {
 final class TenantTenderMode {static function enabled():bool{return true;}}
 final class TenantCustomerRelation {static function tenderContext(\PDO $p):array{return ['actor'=>1,'tenant'=>1,'workspace'=>1];}}
 final class PermissionFormContext {static function verify(mixed ...$args):array{return ['type'=>'tender_approval','tenant'=>1,'subject'=>138,'expected'=>str_repeat('a',64),'request'=>str_repeat('b',32),'workspace'=>1,'operation'=>$GLOBALS['operation'],'round'=>2,'submission'=>3];}}
 class PermissionConflict extends \DomainException {}
 final class TenantTenderWorkspace {function __construct(mixed ...$args){} function requireWrite(mixed ...$args):void{}}
 final class TenantTenderRequests {function __construct(mixed ...$args){} function originalsAvailable(int $actor,array $docs):bool{return true;} function requireOriginalDocuments(mixed ...$args):void{}}
 final class TenantTenderDocuments {function __construct(mixed ...$args){} function authorize(mixed ...$args):array{return ['id'=>138,'status_code'=>'approval'];} function listing(mixed ...$args):array{return [];}}
 final class TenantTenderApproval {function __construct(mixed ...$args){}}
 final class TenantTenderCorrection {function __construct(mixed ...$args){}}
 final class TenantTenderArchive {function __construct(mixed ...$args){}}
 class TenantTenderSubmission {function __construct(mixed ...$args){} function allowed(mixed ...$args):bool{return true;} function record(mixed ...$args):int{$GLOBALS['record']=$args;return 1;}}
 final class TenantTenderResult extends TenantTenderSubmission {}
}
namespace {
 function csrf_check():void{} function e(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
 if(isset($argv[1])){
  foreach(['app/Views/ViewRenderer.php','app/Http/Controller/AbstractController.php','app/Views/TenderGuide.php','app/Http/Controller/TenantTenderApprovalController.php'] as $path)require dirname(__DIR__).'/'.$path;
  [$operation,$mode]=explode(':',$argv[1]);$GLOBALS['operation']=$operation;
  $_GET=['id'=>'138','tenant'=>'1','guide'=>'7'];$_SERVER['REQUEST_METHOD']='POST';$_SESSION=['tenant_permission_form_key'=>'synthetic'];
  $_POST=['context'=>'signed','signature'=>'signed','channel'=>'portal','submission_note'=>'Notiz','submitted_at'=>'2026-10-02T08:00','result_outcome'=>'won','result_reason'=>'','result_note'=>'Notiz','decided_at'=>'2026-10-02T08:00'];
  if($mode==='supplied')$_POST+=['destination'=>'Portal A','external_reference'=>'Receipt A','result_reference'=>'Award A'];
  if($mode==='array')$_POST[$operation==='submit'?'destination':'result_reference']=['invalid'];
  if($mode==='null')$_POST[$operation==='submit'?'external_reference':'result_reference']=null;
  register_shutdown_function(static function(){echo "\nSTATE=".json_encode(['status'=>http_response_code()?:200,'redirect'=>$GLOBALS['redirect']??null,'record'=>$GLOBALS['record']??null],JSON_THROW_ON_ERROR);});
  echo (new App\Http\Controller\TenantTenderApprovalController())->index();exit;
 }
 foreach(['submit','result'] as $operation)foreach(['omitted','supplied','array','null'] as $mode){
  $p=proc_open([PHP_BINARY,__FILE__,$operation.':'.$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$code=proc_close($p);
  if($code!==0||$err!=='')throw new RuntimeException($operation.':'.$mode.': '.$err.' '.$out);
  [, $json]=explode("\nSTATE=",$out);$state=json_decode($json,true,512,JSON_THROW_ON_ERROR);
  if(in_array($mode,['array','null'],true)){if($state['status']!==422||$state['record']!==null)throw new RuntimeException('Malformed optional input accepted');continue;}
  if($state['status']!==303||!str_contains($state['redirect'],'step=7'))throw new RuntimeException('Valid omitted/supplied metadata rejected or guide context lost');
  $expected=$operation==='submit'?($mode==='omitted'?['','']:['Portal A','Receipt A']):($mode==='omitted'?['']:['Award A']);
  if(array_slice($state['record'],7,count($expected))!==$expected)throw new RuntimeException('Optional metadata was lost or fabricated');
 }
 echo "Tender metadata controller: omitted values, preserved older forms, malformed inputs and guide redirect passed.\n";
}
