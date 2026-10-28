<?php
declare(strict_types=1);
namespace App\Auth {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    final class Auth {
        public static int $actor=1;
        public static bool $loggedIn=true;
        public static function requireLogin():void { if(!self::$loggedIn) throw new \RuntimeException('login-required'); }
        public static function user():array {return ['id'=>self::$actor];}
    }
}
namespace App\Core {
    final class Database {
        public static \PDO $connection;
        public static function optionalPdo():?\PDO{return self::$connection;}
        public static function pdo():\PDO {return self::$connection;}
    }
}
namespace {
require dirname(__DIR__).'/app/bootstrap.php';
function page_back_action(string $url,string $label):void { $GLOBALS['back']=[$url,$label]; }
function page_start(string $title,string $subtitle=''):void {echo '<h1>'.e($title).'</h1>';}
function page_end():void {}
$pdo=App\Core\Database::$connection=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT); CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,access_enabled INTEGER); CREATE TABLE user_tenant_memberships(user_id INTEGER,tenant_id INTEGER,status TEXT); CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT); CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'blocked'); INSERT INTO app_tenants VALUES(9,'wenzel',1),(10,'other',1); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin'); INSERT INTO user_roles VALUES(2,1),(3,2),(4,1); INSERT INTO user_tenant_memberships VALUES(1,9,'active'),(3,10,'active');");
$_SESSION=[];putenv('TENANT_WORKSPACE_UI=0');
$service=new App\Services\FreightConverterAccess($pdo);
$check=static function(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);};
$check($service->context(1,$_SESSION)['tenant']===9,'Wenzel member allowed');
$check($service->context(2,$_SESSION)['tenant']===9,'Sysadmin without membership allowed');
foreach([3,4] as $actor){try{$service->context($actor,$_SESSION);throw new RuntimeException('Unexpected access');}catch(DomainException){}}
$pdo->exec("ALTER TABLE app_tenants ADD COLUMN name TEXT; CREATE TABLE tenant_workspace_releases(tenant_id INTEGER,is_ready INTEGER); INSERT INTO tenant_workspace_releases VALUES(9,1),(10,1); INSERT INTO user_tenant_memberships VALUES(1,10,'active');");
putenv('TENANT_WORKSPACE_UI=1');
$session=['tenant_workspace'=>['actor'=>1,'tenant'=>10,'revision'=>'fixture','domain'=>hash('sha256','|local-neutral')]];
try{$service->context(1,$session);throw new RuntimeException('Foreign workspace allowed');}catch(App\Tenancy\PermissionConflict){}
$session['tenant_workspace']['tenant']=9;
$check($service->context(1,$session)['tenant']===9,'Selected Wenzel workspace allowed');
$session['tenant_workspace']['tenant']=10;
$check($service->context(2,$session)['tenant']===9,'Global Sysadmin retains Wenzel tool access');
putenv('TENANT_WORKSPACE_UI=0');
$pdo->exec('DELETE FROM user_roles WHERE user_id=2');
try{$service->context(2,$_SESSION);throw new RuntimeException('Revoked role allowed');}catch(DomainException){}
$pdo->exec("UPDATE user_tenant_memberships SET status='inactive' WHERE user_id=1");
$check(!App\Services\FreightConverterAccess::menu(['id'=>1]),'Revoked membership hidden');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1");
$router=require dirname(__DIR__).'/app/Http/routes.php';
foreach(['/system/tools/freight-converter','/system/tools/freight-converter/script'] as $path){
 App\Auth\Auth::$loggedIn=false;
 try{$router->dispatch('GET',$path);throw new RuntimeException('Anonymous allowed');}catch(RuntimeException $e){$check($e->getMessage()==='login-required','Login checked before controller');}
 App\Auth\Auth::$loggedIn=true;App\Auth\Auth::$actor=3;
 ob_start();$router->dispatch('GET',$path);$denied=ob_get_clean();
 $check(http_response_code()===403&&!str_contains($denied,'GP_NUMMERN'),'Direct path rejects other tenant and superadmin');
 App\Auth\Auth::$actor=1;http_response_code(200);
 ob_start();$router->dispatch('GET',$path);$body=ob_get_clean();
 $check(http_response_code()===200,'Allowed route');
 $check(str_contains($body,str_ends_with($path,'script')?'GP_NUMMERN':'data-owner="1" data-tenant="9"'),'Complete protected response');
}
$check($GLOBALS['back'][0]==='/system','Common header return target');
foreach (['GET','POST'] as $method) {
 App\Auth\Auth::$loggedIn=false;
 try{$router->dispatch($method,'/system/tools/freight-converter/templates');throw new RuntimeException('Anonymous templates allowed');}catch(RuntimeException $e){$check($e->getMessage()==='login-required','Template route requires login');}
 App\Auth\Auth::$loggedIn=true;App\Auth\Auth::$actor=3;
 ob_start();$router->dispatch($method,'/system/tools/freight-converter/templates');$denied=ob_get_clean();
 $check(http_response_code()===403&&!str_contains($denied,'Zellstoff'),'Template route rejects foreign tenant');
}
$check(!is_file(dirname(__DIR__).'/public/assets/admin/freight-converter.js'),'Customer mappings are not public');
echo "Freight converter access: OK (member, sysadmin, blocked user, foreign tenant, superadmin, revocation, page + script routes)\n";
}
