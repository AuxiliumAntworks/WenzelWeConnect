<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static int $actor=1;public static bool $viewAs=false,$impersonating=false;
        public static function user():array{return ['id'=>self::$actor];}
        public static function isViewAsActive():bool{return self::$viewAs;}
        public static function isImpersonating():bool{return self::$impersonating;}
    }
}
namespace App\Core { final class Database {public static \PDO $db;public static function pdo():\PDO{return self::$db;}} }
namespace {
ob_start();
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic">';}
function check(bool $ok,string $why):void{if(!$ok)throw new \RuntimeException($why);}
function denied(callable $fn):void{try{$fn();}catch(\DomainException){return;}throw new \RuntimeException('Expected refusal');}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mail-settings-mariadb-'.$uid;
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic runtime');
$pdo=new \PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_dashboard_preview_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try{
    $pdo->exec('USE `'.$db.'`');\App\Core\Database::$db=$pdo;
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20));INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin');INSERT INTO user_roles VALUES(1,1),(3,1),(4,2)");
    foreach(['tools/local-test/tenant-foundation.sql','tools/local-test/tenant-workspace.sql','tools/local-test/tenant-domains.sql','_database/migrations/344_tenant_design_patterns.sql','_database/migrations/381_tenant_design_parameters.sql'] as $f)foreach(\App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/'.$f)) as $sql)$pdo->exec($sql);
    $pdo->exec("UPDATE app_tenants SET access_enabled=(id=1);INSERT INTO tenant_workspace_releases VALUES(1,1);INSERT INTO tenant_design_permissions VALUES(2,2,1)");
    $pdo->exec("INSERT INTO tenant_design_parameter_profiles(scope_id,values_json) VALUES(0,'{\"color_primary\":\"#82BC21\",\"font_family\":\"Montserrat\"}'),(2,'{\"color_primary\":\"#53B89B\",\"asset:main_logo\":\"synthetic-image\"}'),(3,'{\"color_primary\":\"#123456\"}')");
    $_ENV['TENANT_DESIGN_PARAMETERS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';$_ENV['APP_ENV']='local';
    $service=new \App\Tenancy\TenantDashboardDesignPreview($pdo);$workspace=new \App\Tenancy\TenantWorkspace($pdo,'');$_SESSION=[];$state=$workspace->state(1,$_SESSION);
    check((int)$state['current']['id']===1,'Sysadmin baseline workspace');
    $beforeSession=$_SESSION;$beforeTenants=$pdo->query('SELECT * FROM app_tenants')->fetchAll();$beforeReleases=$pdo->query('SELECT * FROM tenant_workspace_releases')->fetchAll();
    check(count($service->available(1))===3,'Sysadmin without memberships must preview all tenants');
    foreach([2,3,4] as $actor){check($service->available($actor)===[],'Non-sysadmin preview choices');denied(fn()=>$service->load($actor,'2'));}
    foreach(['0','-1','02','999','4294967296',['2'],null,'2x'] as $input)denied(fn()=>$service->load(1,$input));
    $preview=$service->load(1,'2');check($preview['values']['color_primary']==='#53B89B'&&$preview['values']['font_family']==='Montserrat','Own values and base inheritance');
    $result=$service->render(1,$preview,function(){check(\App\Admin\Layout::settings()['color_primary']==='#53B89B','Layout did not use selected theme');check(str_contains(\App\Admin\Layout::assetUrl('main_logo'),'scope=2'),'Logo used wrong tenant');return \App\Tenancy\TenantDesignParameterContext::scope();});
    check($result===2&&!\App\Tenancy\TenantDesignParameterContext::active(),'Render context leaked');
    try{$service->render(1,$preview,fn()=>throw new \RuntimeException('synthetic'));}catch(\RuntimeException){}check(!\App\Tenancy\TenantDesignParameterContext::active(),'Exception leaked context');
    check($service->render(1,$service->load(1,'3'),fn()=>\App\Admin\Layout::settings()['color_primary'])==='#123456','Second preview reused first theme');
    check(\App\Admin\Layout::settings()['color_primary']==='#82BC21','Preview contaminated normal layout');
    check($_SESSION===$beforeSession,'Design preview changed session/workspace');check($pdo->query('SELECT * FROM app_tenants')->fetchAll()===$beforeTenants&&$pdo->query('SELECT * FROM tenant_workspace_releases')->fetchAll()===$beforeReleases,'Preview activated operations');
    denied(function()use($workspace,$state){$workspace->select(1,2,$state['revision'],$_SESSION);});
    check((int)$workspace->state(1,$_SESSION)['current']['id']===1,'Workspace switched despite release gate');
    $header=\App\Views\TenantWorkspaceRenderer::render(['id'=>1]);check(str_contains($header,'/system?design_preview=2')&&str_contains($header,'/system?design_preview=3'),'Sysadmin preview menu missing');check(substr_count($header,'data-tenant-switch-form')===1,'Preview created operational switch forms');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');check($service->available(1)===[],'Role revocation cached');denied(fn()=>$service->render(1,$preview,fn()=>'forbidden'));check(!str_contains(\App\Views\TenantWorkspaceRenderer::render(['id'=>1]),'design_preview='),'Revoked header leaked preview');
    $pdo->exec('INSERT INTO user_roles VALUES(1,1)');$pdo->exec("UPDATE users SET status='locked' WHERE id=1");denied(fn()=>$service->load(1,'2'));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $_ENV['TENANT_DESIGN_PARAMETERS']='0';check($service->available(1)===[],'Disabled feature exposed preview');denied(fn()=>$service->load(1,'2'));$_ENV['TENANT_DESIGN_PARAMETERS']='1';
    // Actual controller must reject before loading operational dashboard services.
    foreach(['view','impersonate','normal','superadmin','invalid'] as $case){
        \App\Auth\Auth::$viewAs=$case==='view';\App\Auth\Auth::$impersonating=$case==='impersonate';\App\Auth\Auth::$actor=match($case){'normal'=>2,'superadmin'=>4,default=>1};$_GET=['design_preview'=>$case==='invalid'?['2']:'2'];
        http_response_code(200);ob_start();(new \App\Http\Controller\DashboardController())->index();$output=ob_get_clean();check(http_response_code()===403&&$output!=='','Controller access check missing: '.$case);
    }
    \App\Auth\Auth::$viewAs=true;check(!str_contains(\App\Views\TenantWorkspaceRenderer::render(['id'=>1]),'design_preview='),'View-as header allows preview');
    echo "Dashboard design preview: live sysadmin, account/role revocation, no membership requirement, shared theme/assets, context cleanup, unchanged session/releases, selector and controller denials passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
ob_end_flush();
}
