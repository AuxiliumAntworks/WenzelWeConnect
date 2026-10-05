<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static int $actor=1;public static bool $viewAs=false,$impersonating=false;
        public static function requireLogin():void {}
        public static function requirePermission(string $permission):void {if($permission!=='customers.edit')throw new \RuntimeException('Unexpected permission');}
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
$db='weconnect_wemail_design_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try{
    $pdo->exec('USE `'.$db.'`');\App\Core\Database::$db=$pdo;
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20));INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin');INSERT INTO user_roles VALUES(1,1),(3,1),(4,2)");
    foreach(['tools/local-test/tenant-foundation.sql','tools/local-test/tenant-workspace.sql','tools/local-test/tenant-domains.sql','_database/migrations/344_tenant_design_patterns.sql','_database/migrations/381_tenant_design_parameters.sql'] as $f)foreach(\App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/'.$f)) as $sql)$pdo->exec($sql);
    $pdo->exec("UPDATE app_tenants SET access_enabled=1;INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,0);INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(2,2,'active')");
    $logo='<svg xmlns="http://www.w3.org/2000/svg" width="30" height="20"><text y="15">GM</text></svg>';
    $sha=hash('sha256',$logo);
    $pdo->prepare('INSERT INTO tenant_design_parameter_assets(sha256,mime_type,file_name,contents) VALUES(?,?,?,?)')->execute([$sha,'image/svg+xml','test.svg',$logo]);
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles(scope_id,values_json) VALUES(?,?)')->execute([0,json_encode(['color_primary'=>'#82BC21','font_family'=>'Montserrat'])]);
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles(scope_id,values_json) VALUES(?,?)')->execute([2,json_encode(['color_primary'=>'#53B89B','asset:main_logo'=>$sha])]);
    $_ENV['TENANT_DESIGN_PARAMETERS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';$_ENV['APP_ENV']='local';
    $service=new \App\Tenancy\TenantWeMailDesign($pdo);$session=[];
    $design=$service->load(2,$session);
    check((int)$design['tenant']['id']===2,'Ordinary member must use current workspace without design administration grant');
    check($design['values']['color_primary']==='#53B89B'&&$design['values']['font_family']==='Montserrat','Own values/base inheritance');
    $before=$session;$beforeProfiles=$pdo->query('SELECT * FROM tenant_design_parameter_profiles')->fetchAll();
    $service->render(2,$session,function(){
        check(\App\Admin\Layout::settings()['color_primary']==='#53B89B','Layout profile not applied');
        check(str_contains(\App\Admin\Layout::assetUrl('main_logo_dark'),'/mail/design-media?tenant=2'),'Logo route must not require administration grant');
    });
    check($session===$before&&!\App\Tenancy\TenantDesignParameterContext::active(),'Render changes context/session');
    check($service->media(2,$session,2,'main_logo_dark')['contents']===$logo,'Dark logo fallback within same profile');
    \App\Auth\Auth::$actor=2;$_SESSION=$session;$_GET=['tenant'=>'2','key'=>'main_logo_dark'];
    $controller=new \App\Http\Controller\WeMailDesignController();
    check($controller->media()===$logo,'Ordinary user cannot load actual logo controller');
    foreach([['tenant'=>['2'],'key'=>'main_logo'],['tenant'=>'1','key'=>'main_logo'],['tenant'=>'2','key'=>'customer_document_letterhead_pdf'],['tenant'=>'2','key'=>['main_logo']]] as $invalid){
        $_GET=$invalid;http_response_code(200);check($controller->media()===''&&http_response_code()===404,'Media controller accepted invalid/fremd context');
    }
    $_GET=[];http_response_code(200);
    $router=require dirname(__DIR__).'/app/Http/routes.php';$routes=(new \ReflectionProperty($router,'routes'))->getValue($router);
    check($routes['GET']['/mail/design-media']['access']==='customers.edit','Design media has wrong route permission');
    check($routes['GET']['/mail/design-media']['handler']===[\App\Http\Controller\WeMailDesignController::class,'media'],'Design media wrong route');
    denied(fn()=>$service->media(2,$session,1,'main_logo'));denied(fn()=>$service->media(2,$session,2,'customer_document_letterhead_pdf'));
    try{$service->render(2,$session,fn()=>throw new \RuntimeException('synthetic'));}catch(\RuntimeException){}
    check(!\App\Tenancy\TenantDesignParameterContext::active(),'Exception leaked design');
    check($pdo->query('SELECT * FROM tenant_design_parameter_profiles')->fetchAll()===$beforeProfiles,'Display changed saved design');
    $pdo->exec("UPDATE tenant_design_parameter_profiles SET values_json='{\"color_primary\":\"#123456\"}' WHERE scope_id=0");
    check($service->load(2,$session)['values']['color_primary']==='#53B89B','Own value overwritten by base');
    $pdo->exec("UPDATE tenant_design_parameter_profiles SET values_json='{}' WHERE scope_id=2");
    check($service->load(2,$session)['values']['color_primary']==='#123456','Inheritance did not update');
    $sysSession=[];$workspace=new \App\Tenancy\TenantWorkspace($pdo);$state=$workspace->state(1,$sysSession);
    $workspace->select(1,2,$state['revision'],$sysSession);
    check((int)$service->load(1,$sysSession)['tenant']['id']===2,'Global sysadmin without membership');
    $state=$workspace->state(1,$sysSession);$workspace->select(1,1,$state['revision'],$sysSession);
    check((int)$service->load(1,$sysSession)['tenant']['id']===1,'Workspace change not observed');
    denied(fn()=>$service->media(1,$sysSession,2,'main_logo'));
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');check($service->load(1,$sysSession)===null,'Revoked role retained tenant design');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=2");check($service->load(2,$session)===null,'Revoked access retained tenant design');
    $pdo->exec("UPDATE users SET status='active' WHERE id=2;UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2");check($service->load(2,$session)===null,'Revoked access retained tenant design');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2;UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=2");check($service->load(2,$session)===null,'Revoked access retained tenant design');
    $empty=[];check($service->load(4,$empty)===null,'Superadmin gained tenant design'); // Superadmin is not a global sysadmin.
    $_ENV['TENANT_DESIGN_PARAMETERS']='0';check($service->render(2,$session,fn()=>'legacy')==='legacy','Disabled flag changed legacy rendering');
    echo "WeMail design: current workspace, inheritance, ordinary member without design grants, global sysadmin, account/role/membership/release revocation, scoped logo access and context cleanup passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
ob_end_flush();
}
