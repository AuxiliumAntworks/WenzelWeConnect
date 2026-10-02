<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {
 static function requireLogin():void{if($GLOBALS['case']==='login')throw new \RuntimeException('Login required',403);}
 static function requirePermission(string $permission):void{$GLOBALS['permissions'][]=$permission;}
 static function isViewAsActive():bool{return $GLOBALS['case']==='view_as';}static function isImpersonating():bool{return false;}
}}
namespace App\Core {final class Database {static function pdo():\PDO{return new \PDO('sqlite::memory:');}}}
namespace App\Views {final class ViewRenderer {function render(string $view,array $data):string{$GLOBALS['rendered']=$data;return 'FORM';}}}
namespace App\Tenancy {
 final class TenantTenderMode {static function enabled():bool{return $GLOBALS['case']!=='disabled';}}
 final class TenantCustomerRelation {static function tenderContext(\PDO $pdo):array{return ['actor'=>7,'tenant'=>2,'workspace'=>5];}}
 final class TenantTenderOverview {
  function __construct(mixed ...$args){}function capture(int $actor,int $tenant,int $id):array{$GLOBALS['capture']=[$actor,$tenant,$id];return ['tender'=>['title'=>'Synthetic']];}
  static function version(array $report):string{return str_repeat('a',64);}static function ids(mixed $ids,int $max=100):array{if(!is_array($ids))throw new \InvalidArgumentException('Invalid ids');return $ids;}
  function file(int $actor,int $tenant,int $id,string $expected,array $selected):array{$GLOBALS['file_calls']++;if($GLOBALS['case']==='revoked')throw new \DomainException('Revoked');if($GLOBALS['case']==='stale')throw new PermissionConflict('Changed');return ['name'=>'overview.pdf','bytes'=>'%PDF-synthetic'];}
 }
 final class TenantTenderOverviewDelivery {
  function __construct(mixed ...$args){}function authorize(int ...$ids):void{if($GLOBALS['case']==='no_write')throw new \DomainException('No edit');}
  function recipients(int ...$ids):array{return [];}function history(int ...$ids):array{return [];}function ready():bool{return true;}function unresolved(int ...$ids):bool{return false;}
  function send(mixed ...$args):string{$GLOBALS['send_calls']++;throw new \InvalidArgumentException('Synthetic invalid recipient');}
 }
}
namespace {
 function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
 function csrf_check():void{if($GLOBALS['case']==='csrf')throw new DomainException('CSRF');$GLOBALS['csrf']=true;}
 $root=dirname(__DIR__);foreach(['/app/Tenancy/PermissionConflict.php','/app/Tenancy/PermissionFormContext.php','/app/Http/Controller/AbstractController.php','/app/Http/Controller/TenantTenderOverviewController.php'] as $file)require $root.$file;
 foreach(['get','pdf','send_get','send_invalid','bad','array','disabled','login','revoked','stale','csrf','signature','workspace','tenant','mode','actor','expired','view_as','no_write'] as $case){
  $GLOBALS['case']=$case;$GLOBALS['permissions']=[];$GLOBALS['file_calls']=$GLOBALS['send_calls']=0;unset($GLOBALS['rendered'],$GLOBALS['capture']);http_response_code(200);$_SESSION=['tenant_permission_form_key'=>'secret'];
  $send=in_array($case,['send_get','send_invalid','view_as','no_write']);$_SERVER['REQUEST_METHOD']=in_array($case,['get','send_get','bad','array','disabled','login','view_as','no_write'])?'GET':'POST';
  $_GET=['id'=>$case==='bad'?'0':($case==='array'?[]:'125')];
  $context=['actor'=>7,'tenant'=>2,'subject'=>125,'workspace'=>5,'type'=>'tender_overview','send'=>$send,'operation'=>'create','expected'=>str_repeat('a',64),'request'=>str_repeat('b',32)];
  if(in_array($case,['workspace','tenant','actor']))$context[$case]=99;
  if($case==='mode')$context['send']=true;if($case==='expired')$context['expires']=time()-1;
  $_POST=App\Tenancy\PermissionFormContext::sign($context,'secret')+['subject'=>'Synthetic','body'=>'','recipient_ids'=>[]];if($case==='signature')$_POST['signature']='invalid';
  $controller=new App\Http\Controller\TenantTenderOverviewController();$response=$send?$controller->send():$controller->pdf();
  $expected=match($case){'get','pdf','send_get'=>200,'stale'=>409,'bad','array','revoked','send_invalid'=>422,'disabled'=>404,default=>403};
  if(http_response_code()!==$expected)throw new RuntimeException('HTTP status '.$case.': '.http_response_code());
  if($case==='pdf'&&($response!=='%PDF-synthetic'||$GLOBALS['capture']!==[7,2,125]||$GLOBALS['file_calls']!==1))throw new RuntimeException('Context or output missing');
  if($case!=='pdf'&&str_contains($response,'%PDF'))throw new RuntimeException('PDF released despite denial');
  if(in_array($case,['csrf','signature','workspace','tenant','mode','actor','expired'])&&($GLOBALS['file_calls']||$GLOBALS['send_calls']))throw new RuntimeException('Mutation before signed/CSRF validation');
  if($case==='send_get'&&!in_array('tenders.edit',$GLOBALS['permissions']))throw new RuntimeException('Send route lacks edit check');
  if($case==='stale'&&($response!=='FORM'||$GLOBALS['rendered']['error']!=='Changed'))throw new RuntimeException('Conflict form not recoverable');
 }
 echo "Overview controller: signed actor/tenant/object/workspace/mode, expiry, CSRF, permission/view-as checks, PDF download and recoverable conflicts passed.\n";
}
