<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
use App\Tenancy\TenantLoginAccess as Gate;
function loginAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT); CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER); CREATE TABLE tenant_workspace_releases(tenant_id INTEGER PRIMARY KEY,is_ready INTEGER); CREATE TABLE user_tenant_memberships(user_id INTEGER,tenant_id INTEGER,status TEXT)');
require __DIR__.'/support/tenant_administration_global_roles.php';
$pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'); INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel','wenzel.example.test',1),(2,'globalmind','GlobalMind','globalmind.example.test',1); INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1); INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,2,'active'),(3,1,'active')");
$_ENV['APP_ENV']='local';$_ENV['TENANT_WORKSPACE_UI']='1';
$w=['HTTP_HOST'=>'wenzel.example.test'];$g=['HTTP_HOST'=>'globalmind.example.test'];
loginAssert(Gate::allows($pdo,1,$w)&&Gate::allows($pdo,2,$g),'Own domain denied');
loginAssert(!Gate::allows($pdo,1,$g)&&!Gate::allows($pdo,2,$w),'Foreign domain allowed');
loginAssert(!Gate::allows($pdo,3,$w),'Locked user allowed');
foreach([[],['HTTP_HOST'=>'unknown.example.test'],['HTTP_HOST'=>'unknown.example.test','HTTP_X_FORWARDED_HOST'=>'wenzel.example.test']] as $server)loginAssert(!Gate::allows($pdo,1,$server),'Host fallback allowed');
loginAssert(Gate::allows($pdo,1,['HTTP_HOST'=>'127.0.0.1:8088']),'Synthetic local host denied');
foreach([['user_tenant_memberships',"status='disabled'","status='active'"],['app_tenants','access_enabled=0','access_enabled=1'],['tenant_workspace_releases','is_ready=0','is_ready=1']] as [$table,$deny,$restore]){
 $pdo->exec("UPDATE $table SET $deny");loginAssert(!Gate::allows($pdo,1,$w),'Revocation not observed');$pdo->exec("UPDATE $table SET $restore");loginAssert(Gate::allows($pdo,1,$w),'Positive control failed');
}
$session=['user_id'=>1,'2fa_passed'=>true,'pre_2fa_user_id'=>1,'pre_device_user_id'=>1,'device_credential_id'=>1,'tenant_workspace'=>['tenant'=>1],'unrelated'=>'keep'];
try{Gate::guardGrant($pdo,1,$g,$session);throw new RuntimeException('Wrong-domain login granted');}catch(DomainException){}
loginAssert($session===['unrelated'=>'keep'],'Failed grant retained authentication');
$pdo->exec("UPDATE app_tenants SET entry_domain='new.example.test' WHERE id=1");
loginAssert(!Gate::allows($pdo,1,$w)&&Gate::allows($pdo,1,['HTTP_HOST'=>'new.example.test']),'Domain change ignored');
// Microsoft service must reject before setting factors or granting a session.
$session=['user_id'=>2,'2fa_passed'=>true];
try{App\Services\LoginSessionService::completeMicrosoft($pdo,$w,$session,['id'=>1,'two_factor_enabled'=>1],'fixture@example.test');throw new RuntimeException('Microsoft grant bypass');}catch(DomainException){}
loginAssert(!isset($session['user_id'])&&!isset($session['pre_2fa_user_id']),'Microsoft retained authentication');
$pdo->exec("UPDATE app_tenants SET entry_domain='shared.example.test'; INSERT INTO user_tenant_memberships VALUES(1,2,'active')");
$shared=['HTTP_HOST'=>'shared.example.test'];
loginAssert(Gate::allows($pdo,1,$shared)&&Gate::allows($pdo,2,$shared),'Shared domain login denied');
$workspace=new App\Tenancy\TenantWorkspace($pdo,'shared.example.test');
$session=[];$state=$workspace->state(1,$session);
loginAssert(count($state['available'])===2&&$state['current']===null,'Shared domain must allow explicit selection');
loginAssert(count($workspace->available(2))===1&&$workspace->available(3)===[],'Shared domain bypassed membership/account restriction');
$_ENV['TENANT_WORKSPACE_UI']='0';loginAssert(Gate::allows($pdo,1,$w),'Legacy mode changed');
echo "Tenant login: domain/member/account/readiness gates, revocation, host forgery, stale-auth cleanup and Microsoft pre-factor rejection passed.\n";
