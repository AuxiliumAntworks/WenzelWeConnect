<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {public static function requireLogin():void{}public static function requirePermission(string $p):void{if($p!=='offers.edit')throw new \RuntimeException('Permission');}public static function user():array{return ['id'=>7];}}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void{}}}
namespace App\Core {final class Database {public static function pdo():\PDO{return new \PDO('sqlite::memory:');}}}
namespace App\Services {final class CooperationIntroEditor {
 public static int $saves=0;public static string $failure='';public static mixed $text=null;
 public function __construct(\PDO $pdo){}
 public function load(int $actor,int $offer,int $agreement):array{if($offer!==12||$agreement!==4)throw new \DomainException('Forbidden');return ['tenant'=>11,'workspace'=>'legacy','fingerprint'=>'original','agreement'=>['intro_text'=>'Saved text']];}
 public function save(int $actor,int $offer,int $agreement,array $binding,mixed $intro):void{
  if(self::$failure==='input')throw new \InvalidArgumentException('Invalid input');
  if(self::$failure==='conflict')throw new \App\Tenancy\PermissionConflict('Stale form');
  if(self::$failure==='storage')throw new \RuntimeException('Storage unavailable');
  self::$saves++;self::$text=$intro;
 }
}}
namespace App\Tenancy {final class TenantCustomerDocumentMode {public static function selected():bool{return false;}}}
namespace App\Views {final class ViewRenderer {public function render(string $view,array $data):string{return json_encode($data,JSON_THROW_ON_ERROR);}}}
namespace {
require dirname(__DIR__).'/app/bootstrap.php';
function csrf_check():void{if(($_POST['_csrf']??'')!=='synthetic')throw new RuntimeException('CSRF');}
function editCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$_SESSION=[];$_SERVER['REQUEST_METHOD']='GET';$_GET=['offer_id'=>'12','agreement_id'=>'4'];
$c=new App\Http\Controller\CooperationEditController();
$get=json_decode($c->edit(),true);$fields=$get['fields'];
editCheck($get['introText']==='Saved text'&&!$get['blocked'],'Saved intro shown');
$_SERVER['REQUEST_METHOD']='POST';$_POST=$fields+['_csrf'=>'synthetic','offer_id'=>'12','agreement_id'=>'4','intro_text'=>'Own revised text'];
if(getenv('COOP_EDIT_SUCCESS')==='1'){
 register_shutdown_function(static function():void{echo json_encode(['status'=>http_response_code(),'saves'=>App\Services\CooperationIntroEditor::$saves,'text'=>App\Services\CooperationIntroEditor::$text]);});
 $c->edit();throw new RuntimeException('Expected redirect exit');
}
foreach(['input'=>422,'conflict'=>409,'storage'=>503] as $failure=>$status){
 App\Services\CooperationIntroEditor::$failure=$failure;$r=json_decode($c->edit(),true);
 editCheck(http_response_code()===$status&&$r['introText']==='Own revised text'&&$r['fields']===$fields,'Retain draft and original signature: '.$failure);
 editCheck($r['blocked']===($failure==='conflict'),'Conflict blocks overwrite');
}
App\Services\CooperationIntroEditor::$failure='';$_POST['signature']='tampered';$r=json_decode($c->edit(),true);
editCheck($r['blocked']&&http_response_code()===409&&$r['introText']==='Own revised text','Tampering retains draft and blocks');
$wrong=App\Tenancy\PermissionFormContext::sign(['type'=>'cooperation_intro_edit','actor'=>7,'subject'=>12,'agreement'=>5],$_SESSION['tenant_permission_form_key']);
$_POST=array_replace($_POST,$wrong);$r=json_decode($c->edit(),true);editCheck($r['blocked'],'Different agreement binding blocked');
$expired=App\Tenancy\PermissionFormContext::sign(['type'=>'cooperation_intro_edit','actor'=>7,'subject'=>12,'agreement'=>4,'expires'=>time()-1],$_SESSION['tenant_permission_form_key']);
$_POST=array_replace($_POST,$expired);$r=json_decode($c->edit(),true);editCheck($r['blocked'],'Expired context blocked');
$_POST['_csrf']='bad';try{$c->edit();throw new LogicException('Missing CSRF');}catch(RuntimeException $e){editCheck($e->getMessage()==='CSRF','CSRF gate');}
editCheck(App\Services\CooperationIntroEditor::$saves===0,'No invalid writes');
$router=require dirname(__DIR__).'/app/Http/routes.php';$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach(['GET','POST'] as $method){$route=$routes[$method]['/system/offers/cooperation-edit'];editCheck($route['handler']===[App\Http\Controller\CooperationEditController::class,'edit']&&$route['access']==='offers.edit','Declarative route');}
$process=proc_open([PHP_BINARY,__FILE__],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_merge(getenv(),['COOP_EDIT_SUCCESS'=>'1']));
fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
editCheck($code===0,'Success child failed: '.$errors);$result=json_decode($out,true);
editCheck($result===['status'=>303,'saves'=>1,'text'=>'Own revised text'],'Save and redirect');
echo "Cooperation edit controller: saved text, explicit save/303, CSRF, signatures, child binding, expiry, conflict, validation and failure draft retention passed.\n";
}
