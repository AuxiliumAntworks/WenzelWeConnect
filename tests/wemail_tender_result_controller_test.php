<?php
declare(strict_types=1);
namespace App\Core {final class Database{public static function pdo():\PDO{return new class extends \PDO{public function __construct(){}};}}}
namespace App\Auth {final class Auth{static function requireLogin():void{} static function requirePermission(string $p):void{if(!self::can($p))throw new \DomainException('Denied');}static function can(string $p):bool{return ($GLOBALS['scenario']??'')!=='reader'||$p!=='tenders.edit';}static function isViewAsActive():bool{return ($GLOBALS['scenario']??'')==='viewas';}static function isImpersonating():bool{return false;}}}
namespace App\Tenancy {
 final class TenantTenderMode{static function enabled():bool{return true;}}
 final class TenantCustomerRelation{static function tenderContext(\PDO $p):array{return ['actor'=>1,'tenant'=>1,'workspace'=>1];}}
 final class TenantTenderWorkspace{function __construct(mixed ...$a){} function customer(mixed ...$a):array{return ['id'=>7,'name'=>'Selected company <test>'];}}
 final class TenantTenderResultMail{
  static function group(string $group):string{if(!in_array($group,['original','final'],true))throw new \InvalidArgumentException('Invalid group');return $group;}
  function __construct(mixed ...$a){}
  function choices(mixed ...$a):array{$GLOBALS['choices']=$a;return ['count'=>51,'rows'=>[['id'=>1,'title'=>'Synthetic <title>','customer_name'=>'Company','expected'=>str_repeat('a',64)]]];}
  function save(mixed ...$a):int{if(($GLOBALS['scenario']??'')==='conflict')throw new PermissionConflict('Changed concurrently');$GLOBALS['saved']=$a;return 1;}
 }
}
namespace App\Services {final class WeMailTenderSource{static function metadata(mixed ...$a):array{return ['changeKey'=>'v1','subject'=>'Mail <title>','sentDateTime'=>'2026-10-05T08:00:00Z','toRecipients'=>[]];}}}
namespace App\Http {final class SystemUrl{static function canonical(string $url):string{$GLOBALS['redirect']=$url;return $url;}}}
namespace {
 spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file;}});
 require dirname(__DIR__).'/app/Helpers/helpers.php';
 function csrf_check():void{if(($GLOBALS['scenario']??'')==='csrf')throw new DomainException('CSRF rejected');}
 function page_start(mixed ...$a):void{}function page_end():void{}function page_back_action(mixed ...$a):void{}
 if(isset($argv[1])){
  $GLOBALS['scenario']=$scenario=$argv[1];$_GET=['connection_id'=>'1','mailbox_id'=>'1','message_id'=>'synthetic'];$_SESSION=['tenant_permission_form_key'=>str_repeat('k',64)];$_SERVER['REQUEST_METHOD']=(in_array($scenario,['get','get-original'],true)||str_starts_with($scenario,'filter'))?'GET':'POST';
  if($scenario==='filters')$_GET+=['customer_id'=>'7','tender_number'=>'#00135','q'=>'Transport','page'=>'2'];
  $invalid=['filter-array'=>['tender_number'=>['135']],'filter-text'=>['tender_number'=>'abc'],'filter-zero'=>['tender_number'=>'0'],'filter-negative'=>['tender_number'=>'-1'],'filter-overflow'=>['tender_number'=>'99999999999999999999'],'filter-company'=>['customer_id'=>'-1'],'filter-page'=>['page'=>['1']]];
  if(isset($invalid[$scenario]))$_GET+=$invalid[$scenario];
  $context=['actor' =>1,'tenant'=>$scenario==='tenant'?2:1,'subject'=>1,'type'=>'tender_result_mail','source'=>['connection_id'=>1,'mailbox_id'=>1,'message_id'=>'synthetic'],'change_key'=>'v1','workspace'=>$scenario==='workspace'?2:1,'expected'=>str_repeat('a',64),'request'=>str_repeat('b',32)];
  if(in_array($scenario,['original','get-original'],true)){$context['group']='original';$_GET['group']='original';}
  if($scenario==='invalid-group')$context['group']='archive';
  if($scenario==='unsigned-group')$_GET['group']='original';
  $_POST=App\Tenancy\PermissionFormContext::sign($context,$_SESSION['tenant_permission_form_key'])+['body'=>'Meine Eingabe <test>'];
  if($scenario==='signature')$_POST['signature']='invalid';
  ob_start();register_shutdown_function(static function(){ $html=ob_get_clean();echo json_encode(['status'=>http_response_code()?:200,'html'=>$html,'saved'=>isset($GLOBALS['saved']),'choices'=>$GLOBALS['choices']??null,'redirect'=>$GLOBALS['redirect']??null],JSON_THROW_ON_ERROR);});
  echo (new App\Http\Controller\WeMailTenderResultController())->index();exit;
 }
 foreach(['get','original','get-original','unsigned-group','invalid-group','filters','filter-array','filter-text','filter-zero','filter-negative','filter-overflow','filter-company','filter-page','success','conflict','tenant','workspace','signature','csrf','reader','viewas'] as $scenario){
  $p=proc_open([PHP_BINARY,__FILE__,$scenario],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$code=proc_close($p);
  if($code!==0||$err!=='')throw new RuntimeException($scenario.': '.$err.' '.$out);
  $r=json_decode($out,true,512,JSON_THROW_ON_ERROR);
  if(in_array($scenario,['success','original','unsigned-group'],true)){if(!$r['saved']||!str_contains($r['redirect']??'','documents_uploaded=1&'.($scenario==='original'?'step=2':'tab=documents')))throw new RuntimeException('No success redirect');}
  elseif($scenario==='filters'){
   if($r['choices']!==[1,1,'Transport',2,'final',7,135]||$r['saved']||$r['status']!==200)throw new RuntimeException('Combined filters not passed safely');
   foreach(['customer_id=7','tender_number=%2300135','q=Transport','page=3','Selected company &lt;test&gt;'] as $expected)if(!str_contains($r['html'],$expected))throw new RuntimeException('Filter state/pagination lost: '.$expected);
  }
  elseif(str_starts_with($scenario,'filter')){if($r['status']!==422||$r['choices']!==null||$r['saved'])throw new RuntimeException('Invalid filter accepted');}
  elseif(in_array($scenario,['get','get-original'],true)){
   if($scenario==='get-original'&&(!str_contains($r['html'],'Hier als Originaldokument zuordnen')||!str_contains($r['html'],'name="group" value="original"')))throw new RuntimeException('Original selection mode lost');
   if(!str_contains($r['html'],'Mail &lt;title&gt;')||!str_contains($r['html'],'Synthetic &lt;title&gt;')||!str_contains($r['html'],'name="signature"'))throw new RuntimeException('Source/choices not escaped or signed');
  }elseif($r['saved']||!in_array($r['status'],[403,409,422],true))throw new RuntimeException($scenario.' accepted');
 }
 echo "Mail result controller: signed group/tenant/workspace/source, legacy forms, original step 2/final documents tab, CSRF, permissions/view-as, escaped choices, conflict status and success return passed.\n";
}
