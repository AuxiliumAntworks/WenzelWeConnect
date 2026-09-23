<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static bool $blocked=false;
  public static function requireLogin():void {}
  public static function user():array {return ['id'=>4];}
  public static function isViewAsActive():bool {return self::$blocked;}
  public static function isImpersonating():bool {return false;}
 }
}
namespace App\Core {final class Database {public static function pdo():mixed{return null;}}}
namespace App\Admin {
 final class NavigationCatalog {public static function groups(?array $user):array{return ['tools'=>['label'=>'Tools','sections'=>[''=>[['/one','One','grid']]]]];}}
 final class Layout {public static function withDesignPreview(array $values,callable $render):string{return $render();}}
}
namespace App\Tenancy {
 final class TenantDesignService {public function __construct(mixed $pdo){} public function load(int $actor,int $tenant):array{return ['effective'=>[]];}}
 final class TenantMenuService {
  public static bool $admin=true;public static int $revision=0;public static array $saved=[];
  public function __construct(mixed $pdo){}
  public function tenants(int $actor):array {if(!self::$admin)throw new \DomainException('denied');return [['id'=>1,'name'=>'One'],['id'=>2,'name'=>'Two']];}
  public function load(int $actor,int $tenant):array {if(!in_array($tenant,[1,2],true))throw new \DomainException('tenant');return ['target'=>['id'=>$tenant,'name'=>'Tenant'],'values'=>[],'revision'=>self::$revision];}
  public function save(int $actor,int $tenant,int $expected,array $values,array $catalog):void {self::$saved=[$tenant,$values];self::$revision++;}
 }
}
namespace App\Http\Controller {
 final class TenantDesignController {public static bool $enabled=true;public static function enabled():bool{return self::$enabled;}}
 abstract class AbstractController {
  protected function render(string $view,array $data=[]):string{return json_encode($data,JSON_THROW_ON_ERROR);}
  protected function redirect(string $url,int $status=302):never {throw new \LogicException($url);}
 }
}
namespace {
 require __DIR__.'/../app/Tenancy/PermissionFormContext.php';
 require __DIR__.'/../app/Tenancy/PermissionConflict.php';
 require __DIR__.'/../app/Tenancy/TenantMenuStructure.php';
 require __DIR__.'/../app/Tenancy/TenantMenuPresentation.php';
 require __DIR__.'/../app/Http/Controller/TenantMenuController.php';
 function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
 function csrf_check():void{if(($_POST['_csrf']??'')!=='valid')throw new RuntimeException('csrf');}
 function menuAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
 $controller=new App\Http\Controller\TenantMenuController();$_SESSION=[];$_GET=['tenant'=>'2'];$_SERVER['REQUEST_METHOD']='GET';
 $get=json_decode($controller->index(),true);
 menuAssert($get['tenant']===2&&!$get['preview'],'Wrong initial tenant');
 $key=hash('sha256','tools|/one');
 $_SERVER['REQUEST_METHOD']='POST';$_GET=['tenant'=>'1'];
 $_POST=$get['fields']+['_csrf'=>'valid','operation'=>'preview','items'=>[$key=>['label'=>'Changed','section'=>'Group','order'=>'2']]];
 $preview=json_decode($controller->index(),true);
 menuAssert($preview['tenant']===2&&$preview['preview'],'Query overrode signed tenant');
 menuAssert(App\Tenancy\TenantMenuService::$saved===[],'Preview saved prematurely');
 $_POST=$preview['fields']+['_csrf'=>'valid','operation'=>'save','draft'=>$preview['id'],'items'=>[$key=>['label'=>'Forged']]];
 try{$controller->index();throw new RuntimeException('Missing redirect');}catch(LogicException $e){menuAssert(str_contains($e->getMessage(),'tenant=2&saved=1'),'Wrong save redirect');}
 menuAssert(App\Tenancy\TenantMenuService::$saved[1][$key]['label']==='Changed','Posted values replaced preview');
 http_response_code(200);$controller->index();menuAssert(http_response_code()===409,'Replay accepted');
 $_POST=$get['fields']+['_csrf'=>'valid','operation'=>'preview','items'=>[]];$_POST['signature']='bad';
 http_response_code(200);$controller->index();menuAssert(http_response_code()===403,'Invalid signature accepted');
 $_POST['_csrf']='invalid';try{$controller->index();throw new LogicException('Invalid CSRF accepted');}catch(RuntimeException $e){menuAssert($e->getMessage()==='csrf','Unexpected CSRF result');}
 $_SERVER['REQUEST_METHOD']='GET';App\Tenancy\TenantMenuService::$admin=false;
 http_response_code(200);$controller->index();menuAssert(http_response_code()===403,'Non-admin accepted');
 App\Tenancy\TenantMenuService::$admin=true;App\Auth\Auth::$blocked=true;
 http_response_code(200);$controller->index();menuAssert(http_response_code()===403,'View-as accepted');
 App\Auth\Auth::$blocked=false;App\Http\Controller\TenantDesignController::$enabled=false;
 http_response_code(200);$controller->index();menuAssert(http_response_code()===404,'Disabled feature exposed');
 echo "Tenant menu controller: signed scope, CSRF, preview/save separation, immutable draft, replay, role and feature gates passed.\n";
}
