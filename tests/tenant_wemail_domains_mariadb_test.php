<?php
declare(strict_types=1);

// Disposable synthetic database only; never load application .env or bootstrap.
spl_autoload_register(static function(string $class):void {
    if (str_starts_with($class, 'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
use App\Tenancy\TenantDomain;
use App\Tenancy\TenantWorkspace;
use App\Tenancy\TenantLoginAccess;
use App\Tenancy\TenantWeMailDesign;
use App\Tenancy\PermissionConflict;
function verify(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function refuses(callable $fn,string $type=DomainException::class):void {
    try {$fn();} catch(Throwable $e) {verify($e instanceof $type,'Unexpected exception: '.$e::class);return;}
    throw new RuntimeException('Expected refusal');
}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mail-settings-mariadb-'.$uid;
verify(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Runtime ownership');
verify(trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
verify(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong database server');
$db='weconnect_wemail_domains_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)); CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(100),entry_domain VARCHAR(253),access_enabled INT); CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready INT); CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED,tenant_id INT UNSIGNED,status VARCHAR(20))');
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active'),(5,'active'); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin'); INSERT INTO user_roles VALUES(3,1),(4,1),(5,2)");
    // Both tenants may share the canonical WeConnect entry. Mail aliases remain unambiguous.
    $pdo->exec("INSERT INTO app_tenants VALUES(17,'wenzel','Wenzel','weconnect.wenzel-logistics.com',1),(29,'globalmind','Global Mind','weconnect.wenzel-logistics.com',1); INSERT INTO tenant_workspace_releases VALUES(17,1),(29,1); INSERT INTO user_tenant_memberships VALUES(1,17,'active'),(1,29,'active'),(2,17,'active')");
    foreach(['_database/migrations/344_tenant_design_patterns.sql','_database/migrations/381_tenant_design_parameters.sql'] as $file) {
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/'.$file)) as $sql)$pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO tenant_design_parameter_profiles(scope_id,values_json) VALUES(0,'{\"color_primary\":\"#82BC21\"}'),(29,'{\"color_primary\":\"#53B89B\"}')");
    $_ENV['APP_ENV']='local';$_ENV['TENANT_WORKSPACE_UI']='1';$_ENV['TENANT_DESIGN_PARAMETERS']='1';
    $gm='wemail.global-mind.at';
    $canonicalGlobal='weconnect.global-mind.at';
    verify(TenantDomain::tenants($canonicalGlobal,false,$pdo)===['globalmind'],'Global Mind WeConnect domain');
    $canonicalSession=[];
    verify((int)(new TenantWorkspace($pdo,$canonicalGlobal))->state(1,$canonicalSession)['current']['id']===29,'Global Mind WeConnect automatic selection');$w='wemail.wenzel-logistics.com';
    foreach([$gm,strtoupper($gm).':443',$gm.'.',$gm.':80'] as $host)verify(TenantDomain::tenants($host,false,$pdo)===['globalmind'],'Exact alias normalization');
    verify(TenantDomain::tenants($w,false,$pdo)===['wenzel'],'Wenzel alias');
    foreach(['wemail.global-mind.at.evil.test','evil@wemail.global-mind.at','https://'.$gm,$gm.':8088',$gm."\n",'wemail.unknown.test'] as $host) {
        verify(TenantDomain::dedicatedTenant($host)===null&&TenantDomain::tenants($host,false,$pdo)===[],'Forged alias');
        verify(!TenantLoginAccess::allows($pdo,1,['HTTP_HOST'=>$host,'HTTP_X_FORWARDED_HOST'=>$gm]),'Forwarded host bypass');
    }
    $workspace=new TenantWorkspace($pdo,$gm);$session=[];$state=$workspace->state(1,$session);
    verify(count($state['available'])===1&&(int)$state['current']['id']===29,'Direct domain must select Global Mind');
    $revision=$state['revision'];$workspace->requireCurrent(1,29,$session);
    verify($workspace->state(1,$session)['revision']===$revision,'Ordinary reload must retain forms');
    refuses(fn()=>$workspace->requireCurrent(1,17,$session),PermissionConflict::class);
    refuses(fn()=>$workspace->select(1,17,$revision,$session));
    $workspace->select(1,29,$revision,$session);
    verify((int)$workspace->state(1,$session)['current']['id']===29,'Allowed write context');
    $shared=new TenantWorkspace($pdo,'weconnect.wenzel-logistics.com');$oldSession=[];$old=$shared->state(1,$oldSession);
    verify($old['current']===null&&count($old['available'])===2,'Shared WeConnect behavior changed');
    $shared->select(1,17,$old['revision'],$oldSession);$oldRevision=$oldSession['tenant_workspace']['revision'];
    $direct=$workspace->state(1,$oldSession);
    verify((int)$direct['current']['id']===29&&$direct['revision']!==$oldRevision,'Old Wenzel session not replaced safely');
    refuses(fn()=>$workspace->select(1,29,$oldRevision,$oldSession),PermissionConflict::class);
    $oldSession['tenant_workspace']['tenant']=17;
    verify((int)$workspace->state(1,$oldSession)['current']['id']===29,'Same-host stale workspace');
    foreach([1=>true,2=>false,3=>false,4=>true,5=>false] as $actor=>$allowed) {
        verify(TenantLoginAccess::allows($pdo,$actor,['HTTP_HOST'=>$gm])===$allowed,'Login actor '.$actor);
        $fresh=[];verify(($workspace->state($actor,$fresh)['current']!==null)===$allowed,'Workspace actor '.$actor);
    }
    $_SERVER['HTTP_HOST']=$gm;$_GET=['tenant'=>17];$designSession=[];
    $design=(new TenantWeMailDesign($pdo))->load(1,$designSession);
    verify((int)$design['tenant']['id']===29&&$design['values']['color_primary']==='#53B89B','Actual design context must follow domain, not URL');
    $before=$pdo->query('SELECT * FROM app_tenants ORDER BY id')->fetchAll();
    verify(TenantDomain::baseUrl('globalmind',$pdo)==='https://weconnect.wenzel-logistics.com','Canonical address changed');
    foreach([
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=29","UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=29",1],
        ["UPDATE users SET status='locked' WHERE id=1","UPDATE users SET status='active' WHERE id=1",1],
        ['DELETE FROM user_roles WHERE user_id=4','INSERT INTO user_roles VALUES(4,1)',4],
        ['UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=29','UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=29',4],
        ['UPDATE app_tenants SET access_enabled=0 WHERE id=29','UPDATE app_tenants SET access_enabled=1 WHERE id=29',4],
    ] as [$deny,$restore,$actor]) {
        $fresh=[];$initial=$workspace->state($actor,$fresh);verify($initial['current']!==null,'Positive control');
        $pdo->exec($deny);
        verify(!TenantLoginAccess::allows($pdo,$actor,['HTTP_HOST'=>$gm]),'Revocation not applied to login');
        $revoked=$workspace->state($actor,$fresh);verify($revoked['current']===null&&$revoked['available']===[],'Revocation fell back to Wenzel');
        refuses(fn()=>$workspace->select($actor,29,$initial['revision'],$fresh));
        $pdo->exec($restore);
        verify((int)$workspace->state($actor,$fresh)['current']['id']===29,'Explicit domain not reselected after restored access');
    }
    $_ENV['TENANT_WORKSPACE_UI']='0';
    verify(!TenantLoginAccess::allows($pdo,4,['HTTP_HOST'=>$gm]),'Disabled feature exposed new host');
    verify(TenantLoginAccess::allows($pdo,1,['HTTP_HOST'=>'weconnect.wenzel-logistics.com']),'Legacy canonical login changed');
    $_ENV['TENANT_WORKSPACE_UI']='1';
    $failed=['user_id'=>2,'tenant_workspace'=>['tenant'=>17],'unrelated'=>'keep'];
    refuses(function()use($pdo,$gm,&$failed){TenantLoginAccess::guardGrant($pdo,2,['HTTP_HOST'=>$gm],$failed);});
    verify($failed===['unrelated'=>'keep'],'Denied grant retained authentication');
    verify($pdo->query('SELECT * FROM app_tenants ORDER BY id')->fetchAll()===$before,'Read path changed master data');
    $pdo->exec("UPDATE app_tenants SET code='renamed-fixture' WHERE code='globalmind'");
    verify(TenantDomain::tenants($gm,false,$pdo)===[],'Missing tenant fallback');
    echo "WeMail domains: direct selection, canonical/shared hosts, stale forms, design context, account/member/role/release revocation, sysadmin, hostile hosts and write checks passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');
}
