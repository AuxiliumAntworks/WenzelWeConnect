<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class):void {
    if(str_starts_with($class,'App\\')){
        $path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if(is_file($path))require_once $path;
    }
});

use App\Database\MigrationRunner;
use App\Tenancy\TenantCooperationIntroSettings;

function introAssert(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
introAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
introAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker missing');
$user=posix_getpwuid($uid)['name'];
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
introAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not the isolated local database');
$database='weconnect_cooperation_intro_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'active'),(5,'locked')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'blocks','Blocks'),(3,'superadmin','Superadmin')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,2),(5,1)');
    $pdo->exec('CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO permissions VALUES(1,'offers.blocks')");
    $pdo->exec('CREATE TABLE role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED,PRIMARY KEY(role_id,permission_id)) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
    foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql'] as $file)
        foreach(MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel'];$g=(int)$tenants['globalmind'];$third=(int)$tenants['wecombi'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(2,$w,'active',NOW()),(3,$w,'active',NOW()),(4,$w,'active',NOW()),(2,$g,'active',NOW())");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'offers',1),($g,'offers',1)");
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES(2,$w,'offers',3),(4,$w,'offers',3)");
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value MEDIUMTEXT,is_active TINYINT NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offer_settings VALUES('cooperation_intro_template','Alte Einstellung',1)");
    $pdo->exec('CREATE TABLE offer_blocks(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),group_code VARCHAR(100),block_type VARCHAR(100),default_data_json MEDIUMTEXT,sort_order INT,deleted_at DATETIME NULL) ENGINE=InnoDB');
    $old='Wenzels bisheriger Text {offer_number}';
    $pdo->prepare("INSERT INTO offer_blocks VALUES(1,'intro.signature','intro','intro_text',?,1,NULL)")->execute([json_encode(['cooperation_intro_template'=>$old],JSON_UNESCAPED_UNICODE)]);
    $runner=new MigrationRunner($pdo,dirname(__DIR__).'/_database/migrations');
    introAssert(count($runner->migrateSelected(['449_tenant_cooperation_intro_settings.sql']))===1,'Intro schema was not installed');
    introAssert($runner->migrateSelected(['449_tenant_cooperation_intro_settings.sql'])===[],'Intro schema migration was not repeatable');
    $service=new TenantCooperationIntroSettings($pdo);
    $deny=static function(callable $call,string $type=DomainException::class) use($pdo):void {
        $before=serialize([$pdo->query('SELECT * FROM tenant_cooperation_intro_settings ORDER BY tenant_id')->fetchAll(),$pdo->query('SELECT * FROM tenant_cooperation_intro_audit ORDER BY id')->fetchAll()]);
        try{$call();throw new LogicException('Denied intro action succeeded');}catch(Throwable $error){introAssert($error instanceof $type,'Unexpected denial '.get_class($error).': '.$error->getMessage());}
        $after=serialize([$pdo->query('SELECT * FROM tenant_cooperation_intro_settings ORDER BY tenant_id')->fetchAll(),$pdo->query('SELECT * FROM tenant_cooperation_intro_audit ORDER BY id')->fetchAll()]);
        introAssert($before===$after,'Denied intro action wrote data');
    };
    $seed=$service->inspectWenzelSeed();
    introAssert($seed['source']==='wenzel_pending'&&$seed['template']===$old,'Wenzel source changed');
    $deny(fn()=>$service->templateForOffer($w));
    introAssert($service->templateForOffer($g)===App\Services\CooperationTemplateService::defaultTemplate(),'Neutral new-tenant default missing');
    $deny(fn()=>$service->seedWenzel(2,$seed['version']));
    $deny(fn()=>$service->seedWenzel(5,$seed['version']));
    $pdo->exec("CREATE TRIGGER intro_seed_audit_failure BEFORE INSERT ON tenant_cooperation_intro_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $deny(fn()=>$service->seedWenzel(1,$seed['version']),PDOException::class);
    $pdo->exec('DROP TRIGGER intro_seed_audit_failure');
    introAssert($service->seedWenzel(1,$seed['version']),'Wenzel seed not applied');
    introAssert(!$service->seedWenzel(1,$service->inspectWenzelSeed()['version']),'Wenzel seed not idempotent');
    $pdo->prepare('UPDATE offer_blocks SET default_data_json=? WHERE id=1')->execute([json_encode(['cooperation_intro_template'=>'Neuer globaler Text'])]);
    introAssert($service->templateForOffer($w)===$old,'Global block changed seeded Wenzel text');
    introAssert($service->introForOffer($w,['offer_number'=>'AN26-0042'])==='Wenzels bisheriger Text AN26-0042','Wenzel variables changed');
    $panel=$service->load(2,$w);
    introAssert(count($service->contexts(2))===1&&$panel['source']==='tenant'&&$panel['template']===$old,'Delegated context or loaded template wrong');
    $deny(fn()=>$service->load(2,$g));
    $deny(fn()=>$service->load(3,$w));
    $deny(fn()=>$service->load(4,$w));
    $deny(fn()=>$service->save(2,$g,$panel['version'],'Foreign'));
    $deny(fn()=>$service->save(3,$w,$panel['version'],'No admin'));
    $deny(fn()=>$service->save(4,$w,$panel['version'],'No blocks'));
    introAssert($service->save(2,$w,$panel['version'],'Mandantentext {customer_name}'),'Delegated save failed');
    introAssert(!$service->save(2,$w,$service->load(2,$w)['version'],'Mandantentext {customer_name}'),'No-op changed data');
    $deny(fn()=>$service->save(2,$w,$panel['version'],'Stale'),App\Tenancy\PermissionConflict::class);
    foreach([
        ["UPDATE users SET status='locked' WHERE id=2","UPDATE users SET status='active' WHERE id=2"],
        ["DELETE FROM role_permissions WHERE role_id=2","INSERT INTO role_permissions VALUES(2,1)"],
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=$w"],
        ["UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w AND scope_code='offers'","UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$w AND scope_code='offers'"],
        ["UPDATE tenant_permission_administrators SET max_access_level=2 WHERE user_id=2","UPDATE tenant_permission_administrators SET max_access_level=3 WHERE user_id=2"],
    ] as [$off,$on]){$pdo->exec($off);$deny(fn()=>$service->save(2,$w,$service->load(1,$w)['version'],'Revoked'));$pdo->exec($on);}
    $pdo->exec("CREATE TRIGGER intro_update_audit_failure BEFORE INSERT ON tenant_cooperation_intro_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $current=$service->load(2,$w);$deny(fn()=>$service->save(2,$w,$current['version'],'Should roll back'),PDOException::class);
    $pdo->exec('DROP TRIGGER intro_update_audit_failure');
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES(2,$g,'offers',3)");
    $new=$service->load(2,$g);
    introAssert($new['source']==='neutral','New tenant inherited Wenzel text');
    introAssert($service->save(2,$g,$new['version'],'Eigenes GlobalMind'),'New tenant save failed');
    introAssert($service->save(1,$g,$service->load(1,$g)['version'],'Sysadmin-Text'),'Sysadmin without membership could not edit');
    $thirdPanel=$service->load(1,$third);
    introAssert($service->save(1,$third,$thirdPanel['version'],'Sysadmin ohne Scope'),'Sysadmin without scope could not edit');
    introAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_scopes WHERE tenant_id=$third")->fetchColumn()===0,'Intro save created a permission scope');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
    $deny(fn()=>$service->save(1,$g,$service->load(2,$g)['version'],'Revoked Sysadmin'));
    introAssert($service->templateForOffer($g)==='Sysadmin-Text'&&$service->templateForOffer($w)==='Mandantentext {customer_name}','Tenant intro separation failed');
    introAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_cooperation_intro_audit')->fetchColumn()===5,'Audit count wrong');
    introAssert(!$pdo->inTransaction(),'Intro settings left transaction open');
    echo "Tenant KV intro: Wenzel snapshot, neutral default, per-tenant edit, global/tenant rights, revocation, stale version, audit rollback and variable parity passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
