<?php
declare(strict_types=1);
namespace App\Core {final class Database{public static function pdo():\PDO{return new class extends \PDO{public function __construct(){}};}}}
namespace App\Auth {final class Auth{static function requireLogin():void{} static function requirePermission(string $p):void{if(!self::can($p))throw new \DomainException('Denied');}static function can(string $p):bool{return ($GLOBALS['scenario']??'')!=='reader'||$p!=='tenders.edit';}static function isViewAsActive():bool{return ($GLOBALS['scenario']??'')==='viewas';}static function isImpersonating():bool{return false;}}}
namespace App\Tenancy {
 final class TenantTenderMode{static function enabled():bool{return true;}}
 final class TenantCustomerRelation{static function tenderContext(\PDO $p):array{return ['actor'=>1,'tenant'=>1,'workspace'=>1];}}
 final class TenantTenderDocuments{function __construct(mixed ...$a){}function authorize(int $a,int $t,int $i,bool $w=false):array{if($w&&($GLOBALS['scenario']??'')==='locked')throw new \DomainException('Locked');return ['id'=>1,'title'=>'Synthetic'];}}
 final class TenantTenderRequests{function __construct(mixed ...$a){}function requireOriginalDocuments(mixed ...$a):void{}}
 final class TenantTenderResultText{
  function __construct(mixed ...$a){}function ready():bool{return true;}
  function current(mixed ...$a):?array{return null;}
  function version(mixed ...$a):string{return str_repeat('a',64);}
  function save(mixed ...$a):int{if(($GLOBALS['scenario']??'')==='conflict')throw new PermissionConflict('Changed concurrently');if(($GLOBALS['scenario']??'')==='invalid')throw new \InvalidArgumentException('Invalid content');$GLOBALS['saved']=$a;return 1;}
 }
}
namespace App\Http {final class SystemUrl{static function canonical(string $url):string{$GLOBALS['redirect']=$url;return $url;}}}
namespace {
 spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file;}});
 require dirname(__DIR__).'/app/Helpers/helpers.php';
 function csrf_check():void{if(($GLOBALS['scenario']??'')==='csrf')throw new DomainException('CSRF rejected');}
 function page_start(mixed ...$a):void{}function page_end():void{}function page_back_action(mixed ...$a):void{}
 if(isset($argv[1])){
  $GLOBALS['scenario']=$scenario=$argv[1];$_GET=['id'=>'1'];$_SESSION=['tenant_permission_form_key'=>str_repeat('k',64)];$_SERVER['REQUEST_METHOD']=$scenario==='get'?'GET':'POST';
  $context=['actor'=>1,'tenant'=>$scenario==='tenant'?2:1,'subject'=>1,'type'=>'tender_result_text','workspace'=>$scenario==='workspace'?2:1,'expected'=>str_repeat('a',64),'request'=>str_repeat('b',32)];
  $_POST=App\Tenancy\PermissionFormContext::sign($context,$_SESSION['tenant_permission_form_key'])+['body'=>'Meine Eingabe <test>'];
  if($scenario==='signature')$_POST['signature']='invalid';
  ob_start();register_shutdown_function(static function(){ $html=ob_get_clean();echo json_encode(['status'=>http_response_code()?:200,'html'=>$html,'saved'=>isset($GLOBALS['saved']),'redirect'=>$GLOBALS['redirect']??null],JSON_THROW_ON_ERROR);});
  echo (new App\Http\Controller\TenantTenderResultTextController())->index();exit;
 }
 foreach(['get','success','conflict','invalid','tenant','workspace','signature','csrf','reader','locked','viewas'] as $scenario){
  $p=proc_open([PHP_BINARY,__FILE__,$scenario],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$code=proc_close($p);
  if($code!==0||$err!=='')throw new RuntimeException($scenario.': '.$err.' '.$out);
  $r=json_decode($out,true,512,JSON_THROW_ON_ERROR);
  if($scenario==='success'){if(!$r['saved']||!str_contains($r['redirect']??'','step=5&result_text_saved=1'))throw new RuntimeException('No success redirect');}
  elseif(in_array($scenario,['get','conflict','invalid'],true)){
   if(!str_contains($r['html'],'data-editorjs="on"')||!str_contains($r['html'],'data-editor-variables='))throw new RuntimeException('Editor missing');
   if($scenario!=='get'&&(!str_contains($r['html'],'Meine Eingabe &lt;test&gt;')||$r['status']!==($scenario==='conflict'?409:422)))throw new RuntimeException('Failed write lost text or status');
  }elseif($r['saved']||!in_array($r['status'],[403,409,422],true))throw new RuntimeException($scenario.' accepted');
 }
 echo "Result controller: signed actor/tenant/workspace, CSRF, permissions/view-as/locks, editor attributes, escaped conflict input and success return passed.\n";
}
