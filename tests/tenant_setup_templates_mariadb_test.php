<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_setup_templates_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'locked')");
    foreach(['tenant-foundation.sql','tenant-registry-administration.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file) {
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    }
    $pdo->exec('INSERT INTO tenant_registry_administrators VALUES (1),(3)');
    $registry = new App\Tenancy\TenantRegistry($pdo);
    $templates = new App\Tenancy\TenantSetupTemplates($pdo);
    repairAssert($templates->available(1) === [], 'Pre-migration administration broken');
    $fails = static function(callable $fn, string $class): void {
        try { $fn(); } catch (Throwable $e) { if ($e instanceof $class) return; throw $e; }
        throw new RuntimeException('Expected '.$class);
    };
    $migrate = static function(string $name) use ($pdo): void {
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/'.$name)) as $sql) $pdo->exec($sql);
    };
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(100),setting_value VARCHAR(100),is_active INT)');
    $pdo->exec("INSERT INTO offer_settings VALUES('customer_default_payment_terms_days','45',1),('customer_default_invoice_cycle_days','60',1),('smtp_password','never-copy',1)");
    foreach(['344_tenant_design_patterns.sql','345_tenant_menu_structure.sql','346_tenant_customer_defaults.sql'] as $file) $migrate($file);
    $pdo->exec("UPDATE tenant_customer_defaults SET payment_terms_days=0,invoice_cycle_days=90 WHERE tenant_id=1");
    $pdo->exec("UPDATE tenant_design_profiles SET values_json=JSON_SET(values_json,'$.color_primary','#123456') WHERE scope_id=0");
    $pdo->exec("UPDATE tenant_design_profiles SET values_json=JSON_OBJECT('admin_brand_title','Wenzel Test','color_text','#222222') WHERE scope_id=1");
    $menu=[hash('sha256','main|/test')=>['label'=>'Test','section'=>'','order'=>2,'hidden'=>1]];
    $pdo->prepare('INSERT INTO tenant_menu_profiles(tenant_id,values_json) VALUES(1,?)')->execute([json_encode($menu)]);
    $migrate('347_tenant_setup_templates.sql');
    $template=$templates->available(1)[0];$tid=(int)$template['id'];$hash=$template['hash'];
    repairAssert($template['values']['customer_defaults']['customer_default_payment_terms_days']===0, 'Current Wenzel value including zero not captured');
    repairAssert($template['values']['design']['color_primary']==='#123456' && $template['values']['design']['admin_brand_title']==='Wenzel Test', 'Effective design not frozen');
    repairAssert($template['values']['menu']===$menu, 'Menu snapshot missing');
    repairAssert(!str_contains($template['values_json'],'never-copy'), 'Secret copied');
    $fails(fn()=>$templates->available(2),DomainException::class);
    $fails(fn()=>$templates->available(3),DomainException::class);
    $fails(fn()=>$registry->save(2,0,0,'denied','Denied',null,$tid,$hash),DomainException::class);
    $fails(fn()=>$registry->save(1,0,0,'stale','Stale',null,$tid,str_repeat('0',64)),App\Tenancy\PermissionConflict::class);
    repairAssert(!(int)$pdo->query("SELECT COUNT(*) FROM app_tenants WHERE code='stale'")->fetchColumn(), 'Stale template left a tenant');
    $id=$registry->save(1,0,0,'from-template','From template',null,$tid,$hash);
    $defaults=new App\Tenancy\TenantCustomerDefaults($pdo);
    repairAssert($defaults->load($id)['customer_default_payment_terms_days']===0 && $defaults->load($id)['customer_default_invoice_cycle_days']===90, 'Defaults copy failed');
    $design=json_decode($pdo->query("SELECT values_json FROM tenant_design_profiles WHERE scope_id=$id")->fetchColumn(),true);
    repairAssert(count($design)===count(App\Tenancy\TenantDesignCatalog::FIELDS) && $design['color_primary']==='#123456', 'Design copy incomplete');
    repairAssert((new App\Tenancy\TenantMenuService($pdo))->read($id)['values']===$menu, 'Menu copy failed');
    repairAssert(!(int)$pdo->query("SELECT access_enabled FROM app_tenants WHERE id=$id")->fetchColumn(), 'Tenant enabled');
    repairAssert(!(int)$pdo->query("SELECT COUNT(*) FROM user_tenant_memberships WHERE tenant_id=$id")->fetchColumn(), 'Membership copied');
    repairAssert(!(int)$pdo->query("SELECT COUNT(*) FROM tenant_design_permissions WHERE scope_id=$id")->fetchColumn(), 'Design grants copied');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_setup_template_applications WHERE tenant_id=$id AND actor_id=1 AND snapshot_hash='$hash'")->fetchColumn()===1, 'Provenance missing');
    foreach(['tenant_customer_defaults_audit'=>'tenant_id','tenant_design_history'=>'scope_id','tenant_menu_history'=>'tenant_id'] as $table=>$column) repairAssert((int)$pdo->query("SELECT COUNT(*) FROM $table WHERE $column=$id")->fetchColumn()===1,'Missing area audit');
    $audit=json_decode($registry->load(1,$id)['history'][0]['after_values'],true);
    repairAssert($audit['setup_template']['hash']===$hash,'Registry provenance missing');
    $fails(fn()=>$registry->save(1,$id,0,'from-template','Changed',null,$tid,$hash),InvalidArgumentException::class);
    $pdo->exec("UPDATE tenant_customer_defaults SET payment_terms_days=120 WHERE tenant_id=1");
    $pdo->exec("UPDATE tenant_design_profiles SET values_json=JSON_SET(values_json,'$.color_primary','#FFFFFF') WHERE scope_id=0");
    $migrate('347_tenant_setup_templates.sql');
    repairAssert(count($templates->available(1))===1 && $templates->available(1)[0]['hash']===$hash,'Migration overwrote snapshot');
    repairAssert($defaults->load($id)['customer_default_payment_terms_days']===0,'Source change propagated');
    $second=$registry->save(1,0,0,'second-copy','Second copy',null,$tid,$hash);
    repairAssert($defaults->load($second)['customer_default_payment_terms_days']===0,'Second copy used live source');
    $pdo->exec("UPDATE tenant_customer_defaults SET payment_terms_days=7 WHERE tenant_id=$id");
    repairAssert($defaults->load($second)['customer_default_payment_terms_days']===0 && $defaults->load(1)['customer_default_payment_terms_days']===120,'Copies not independent');
    $plain=$registry->save(1,0,0,'plain-tenant','Plain tenant');
    repairAssert($defaults->load($plain)['customer_default_payment_terms_days']===30,'Without template changed');
    $fails(fn()=>$templates->applyToNewTenant(1,$plain,$tid,$hash),DomainException::class);
    $pdo->beginTransaction();
    $fails(fn()=>$templates->applyToNewTenant(1,$plain,$tid,$hash),DomainException::class);
    $pdo->rollBack();
    foreach(['tenant_customer_defaults_audit','tenant_design_history','tenant_menu_history','tenant_setup_template_applications','tenant_registry_audit'] as $table) {
        $pdo->exec("CREATE TRIGGER setup_failure BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test failure'");
        $fails(fn()=>$registry->save(1,0,0,'rollback-copy','Rollback',null,$tid,$hash),PDOException::class);
        repairAssert(!(int)$pdo->query("SELECT COUNT(*) FROM app_tenants WHERE code='rollback-copy'")->fetchColumn(),'Partial tenant after audit failure');
        $pdo->exec('DROP TRIGGER setup_failure');
    }
    $migrate('348_customer_default_base.sql');
    repairAssert($defaults->load($plain)['inherited'] && $defaults->load($plain)['customer_default_payment_terms_days']===120,'Tenant without own values did not inherit current base');
    $pdo->exec('UPDATE customer_default_base SET payment_terms_days=42,revision=revision+1 WHERE id=1');
    repairAssert($defaults->load($plain)['customer_default_payment_terms_days']===42,'Base change did not propagate to missing override');
    repairAssert($defaults->load($second)['customer_default_payment_terms_days']===0 && !$defaults->load($second)['inherited'],'Copied own zero was replaced by base');
    repairAssert($defaults->load($id)['customer_default_payment_terms_days']===7,'Own value was replaced by base');
    $pdo->prepare("UPDATE tenant_setup_templates SET values_json=JSON_SET(values_json,'$.secret','invalid') WHERE id=?")->execute([$tid]);
    $fails(fn()=>$registry->save(1,0,0,'changed-template','Changed',null,$tid,$hash),App\Tenancy\PermissionConflict::class);
    $row=$pdo->query('SELECT * FROM tenant_setup_templates')->fetch();
    $fails(fn()=>$registry->save(1,0,0,'bad-template','Invalid',null,$tid,App\Tenancy\TenantSetupTemplates::hash($row)),InvalidArgumentException::class);
    $pdo->exec('DELETE FROM tenant_registry_administrators WHERE user_id=1');
    $fails(fn()=>$registry->save(1,0,0,'revoked','Revoked',null,$tid,$hash),DomainException::class);
    echo "Tenant setup templates: snapshot migration, independence, authorization, validation, creation-only, provenance and atomic rollback passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
