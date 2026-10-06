<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {
 public static int $actor=1; public static bool $view=false; public static bool $impersonation=false;
 public static function requireLogin():void{}
 public static function user():array{return ['id'=>self::$actor];}
 public static function isViewAsActive():bool{return self::$view;}
 public static function isImpersonating():bool{return self::$impersonation;}
}}
namespace App\Core {
 final class Database {public static function pdo():\PDO{return new \PDO('sqlite::memory:');}}
 final class Env {public static function get(string $key):string{return '1';}}
}
namespace App\Tenancy {final class TenantNewsletterPolicy {
 public static array $calls=[]; public static int $revision=1;
 public function __construct(\PDO $pdo){}
 public static function ready(\PDO $pdo):bool{return true;}
 public function authorizeAdministrator(int $actor):void{if($actor!==1)throw new \DomainException('denied');}
 public function load(int $actor,int $tenant):array{return ['target'=>['revision'=>self::$revision,'types'=>['presentation']],'contexts'=>[]];}
 public function save(int $actor,int $tenant,int $expected,array $types):void{if($expected!==self::$revision)throw new PermissionConflict('stale');self::$calls[]=[$actor,$tenant,$expected,$types];}
}}
namespace App\Http\Controller {
 final class TestRedirect extends \RuntimeException{}
 abstract class AbstractController {
  protected function render(string $view,array $data=[]):string{return json_encode($data,JSON_THROW_ON_ERROR);}
  protected function redirect(string $url,int $status=302):never{throw new TestRedirect($url,$status);}
 }
}
namespace {
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function csrf_check():void{if(($_POST['_csrf']??null)!=='synthetic')throw new DomainException('csrf');}
require dirname(__DIR__).'/app/Tenancy/PermissionFormContext.php';
require dirname(__DIR__).'/app/Tenancy/PermissionConflict.php';
require dirname(__DIR__).'/app/Http/Controller/TenantNewsletterPolicyController.php';
function check(bool $ok,string $s):void{if(!$ok)throw new RuntimeException($s);}
$controller=new App\Http\Controller\TenantNewsletterPolicyController();
$_SESSION=[];$_GET=['tenant'=>'2'];$_SERVER['REQUEST_METHOD']='GET';
$get=json_decode($controller->index(),true);$fields=$get['fields'];
check($get['tenant']===2,'GET selected wrong tenant');
$_SERVER['REQUEST_METHOD']='POST';$_POST=$fields+['_csrf'=>'synthetic','types'=>['presentation']];
try{$controller->index();throw new RuntimeException('no redirect');}catch(App\Http\Controller\TestRedirect $e){check($e->getCode()===303&&str_contains($e->getMessage(),'tenant=2'),'Redirect mismatch');}
check(count(App\Tenancy\TenantNewsletterPolicy::$calls)===1,'Save missing');
$_GET=['tenant'=>'1'];check(str_contains($controller->index(),'Formularbezug'),'Cross tenant signed form accepted');
$_GET=['tenant'=>'2'];$_POST['signature']='tampered';check(str_contains($controller->index(),'ungültig'),'Bad signature accepted');
$_POST=$fields+['_csrf'=>'wrong'];check($controller->index()==='csrf','Bad CSRF accepted');
$_POST=$fields+['_csrf'=>'synthetic','types'=>'presentation'];check($controller->index()==='Ungültiges Formular.','Scalar types accepted');
$_POST=$fields+['_csrf'=>'synthetic','types'=>['presentation']];App\Tenancy\TenantNewsletterPolicy::$revision=2;
check(json_decode($controller->index(),true)['error']==='stale','Lost update silently accepted');
App\Auth\Auth::$actor=4;check($controller->index()==='denied','Non sysadmin accepted');
App\Auth\Auth::$actor=1;App\Auth\Auth::$view=true;check(str_contains($controller->index(),'Ansichtswechsel'),'Role view accepted');
App\Auth\Auth::$view=false;App\Auth\Auth::$impersonation=true;check(str_contains($controller->index(),'Ansichtswechsel'),'Impersonation accepted');
check(count(App\Tenancy\TenantNewsletterPolicy::$calls)===1,'Rejected request saved');
echo "OK: policy controller CSRF, actor/tenant binding, stale forms, role views and POST validation\n";
}
