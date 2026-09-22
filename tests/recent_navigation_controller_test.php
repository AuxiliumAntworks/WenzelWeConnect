<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static bool $allowed=true,$viewAs=false,$impersonating=false;
  public static int $actor=7;
  public static function requireLogin():void {if(self::$actor<1)throw new \RuntimeException('Login required',403);}
  public static function requirePermission(string $permission):void {if(!self::$allowed)throw new \RuntimeException('Denied',403);}
  public static function user():array{return ['id'=>self::$actor];}
  public static function isViewAsActive():bool{return self::$viewAs;}
  public static function isImpersonating():bool{return self::$impersonating;}
 }
}
namespace App\Core {final class Database {public static function pdo():\PDO{return new class extends \PDO {public function __construct(){}};}}}
namespace App\Tenancy {
 final class TenantCustomerRelation {
  public static ?array $scope=['tenant'=>1,'workspace'=>'revision-1'];
  public static function context(\PDO $pdo):?array{return self::$scope;}
 }
}
namespace App\Services {
 final class WorkspaceEntityService {
  public static array $denied=[];
  public function __construct(\PDO $pdo,array $user,?int $tenant,array $permissions){}
  public function rows(string $type,string $query='',?int $id=null,bool $currentLeads=false):array{if($currentLeads)return [['type'=>'lead','id'=>3,'title'=>'Open lead']];return in_array($id,self::$denied,true)?[]:[['type'=>$type,'id'=>$id,'title'=>'Allowed entity']];}
 }
}
namespace {
 spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
 function csrf_check():void{if(($_POST['_csrf']??'')!=='token')throw new RuntimeException('CSRF denied',403);}
 function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
 function request(string $method,array $post=[],string $workspace='revision-1'):array{
  $_SERVER['REQUEST_METHOD']=$method;$_POST=$post;$_GET=['workspace'=>$workspace];http_response_code(200);
  return json_decode((new App\Http\Controller\RecentNavigationController())->handle(),true,512,JSON_THROW_ON_ERROR);
 }
 $_SESSION=[];
 $body=['_csrf'=>'token','type'=>'customer','id'=>'1'];
 check(request('GET')['items']===['customer'=>[],'contact'=>[]],'Initial empty response');
 check(request('POST',$body)['items']['customer'][0]['id']===1,'Authorized visit stored');
 $before=$_SESSION;request('POST',array_replace($body,['_csrf'=>'invalid','id'=>'2']));check(http_response_code()===403&&$_SESSION===$before,'CSRF rejected without mutation');
 request('POST',$body,'old-revision');check(http_response_code()===409&&$_SESSION===$before,'Stale workspace rejected');
 request('POST',array_replace($body,['type'=>'offer']));check(http_response_code()===422,'Unsupported entity rejected');
 App\Services\WorkspaceEntityService::$denied=[1];check(request('GET')['items']['customer']===[],'Access removed at next read');
 App\Auth\Auth::$viewAs=true;request('GET');check(http_response_code()===403,'View-as denied');App\Auth\Auth::$viewAs=false;
 App\Auth\Auth::$impersonating=true;request('POST',$body);check(http_response_code()===403,'Impersonation denied');App\Auth\Auth::$impersonating=false;
 App\Auth\Auth::$allowed=false;request('GET');check(http_response_code()===403,'Module permission denied');App\Auth\Auth::$allowed=true;
 App\Auth\Auth::$actor=0;request('GET');check(http_response_code()===403,'Anonymous denied');App\Auth\Auth::$actor=7;
 App\Tenancy\TenantCustomerRelation::$scope=null;
 check(request('GET',[],'legacy')['ok']===true,'Legacy context supported');
 $_GET=['workspace'=>'legacy'];check(json_decode((new App\Http\Controller\RecentNavigationController())->leads(),true)['items']['lead'][0]['id']===3,'Current leads endpoint uses current selection');
 $_GET=['workspace'=>'stale'];(new App\Http\Controller\RecentNavigationController())->leads();check(http_response_code()===409,'Lead menu rejects stale workspace');
 echo "Recent navigation controller tests passed\n";
}
