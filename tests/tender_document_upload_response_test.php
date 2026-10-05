<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {static function requireLogin():void{} static function requirePermission(string $p):void{} static function can(string $p):bool{return true;} static function isViewAsActive():bool{return false;} static function isImpersonating():bool{return false;}}}
namespace App\Core {final class Database {static function pdo():\PDO{return new \PDO('sqlite::memory:');}}}
namespace App\Http {final class SystemUrl {static function canonical(string $url):string{$GLOBALS['responseUrl']=$url;return $url;}}}
namespace App\Tenancy {
 final class TenantTenderMode {static function enabled():bool{return true;}}
 final class TenantCustomerRelation {static function tenderContext(\PDO $p):array{return ['actor'=>1,'tenant'=>1,'workspace'=>1];}}
 final class PermissionFormContext {static function verify(mixed ...$args):array{return ['type'=>'tender_document_batch','tenant'=>1,'subject'=>138,'expected'=>str_repeat('a',64),'request'=>str_repeat('b',32),'workspace'=>1];}}
 class PermissionConflict extends \DomainException {}
 final class TenantTenderRequests {function originalsAvailable(int $actor,array $docs):bool{return true;}}
 final class TenantTenderDocuments {
  const LIMIT=20971520;
  function __construct(mixed ...$args){}
  function authorize(mixed ...$args):array{return ['id'=>138,'status_code'=>'draft'];}
  function listing(mixed ...$args):array{return [['id'=>140,'document_group'=>'original']];}
  function storeBatch(mixed ...$args):array{if(($GLOBALS['responseMode']??'')==='success')return [141];throw new \InvalidArgumentException('Originaldokument und Ergebnisdokument dürfen nicht denselben Dateiinhalt haben.');}
 }
}
namespace App\Http\Controller {function is_uploaded_file(string $path):bool{return $path===($GLOBALS['responseFile']??null)&&is_file($path);}}
namespace {
 function csrf_check():void{} function e(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
 if(isset($argv[1])){
  $root=dirname(__DIR__);foreach(['app/Views/ViewRenderer.php','app/Http/Controller/AbstractController.php','app/Views/TenderGuide.php','app/Http/Controller/TenantTenderDocumentController.php'] as $name)require $root.'/'.$name;
  $GLOBALS['responseMode']=$argv[1];$GLOBALS['responseFile']=$file=tempnam(sys_get_temp_dir(),'upload-response-');file_put_contents($file,'synthetic');
  $_GET=['id'=>'138','tenant'=>'1','guide'=>'2'];$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_ACCEPT']=$argv[1]==='fallback'?'text/html':'application/json';
  $_SESSION=['tenant_permission_form_key'=>'synthetic'];$_POST=['context'=>'signed','signature'=>'signed','document_group'=>'original','note'=>'Notiz bleibt erhalten'];$_FILES=['tender_files'=>['name'=>['original.txt'],'tmp_name'=>[$file],'error'=>[UPLOAD_ERR_OK],'size'=>[9]]];
  register_shutdown_function(static function()use($file){unlink($file);echo "\nSTATE=".json_encode(['status'=>http_response_code()?:200,'redirect'=>$GLOBALS['responseUrl']??null,'flash'=>$_SESSION['tender_document_upload_errors']??null],JSON_THROW_ON_ERROR);});
  echo (new App\Http\Controller\TenantTenderDocumentController())->upload();exit;
 }
 foreach(['error','success','fallback'] as $mode){
  $p=proc_open([PHP_BINARY,__FILE__,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$code=proc_close($p);
  if($code!==0||$err!=='')throw new RuntimeException($mode.': '.$err.' '.$out);
  [$body,$meta]=explode("\nSTATE=",$out);$state=json_decode($meta,true,512,JSON_THROW_ON_ERROR);
  if($mode==='error'){$payload=json_decode($body,true,512,JSON_THROW_ON_ERROR);if($state['status']!==422||!str_contains($payload['error'],'denselben Dateiinhalt')||$state['redirect']!==null)throw new RuntimeException('Invalid JSON rejection');}
  if($mode==='success'){$payload=json_decode($body,true,512,JSON_THROW_ON_ERROR);if($state['status']!==200||!str_contains($payload['redirect'],'documents_uploaded=1&step=2'))throw new RuntimeException('Invalid JSON success redirect');}
  if($mode==='fallback'&&($state['status']!==303||!str_contains($state['redirect'],'step=2')||$state['flash']['1:1:138']['note']!=='Notiz bleibt erhalten'))throw new RuntimeException('No-JS fallback loses step or note');
 }
 echo "Upload responses: actual controller JSON error/success and native fallback preserve step and note.\n";
}
