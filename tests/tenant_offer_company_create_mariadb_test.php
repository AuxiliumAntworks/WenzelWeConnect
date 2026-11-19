<?php
declare(strict_types=1);

// Nutzerauftrag 16.11.2026: neues anbietendes Unternehmen je Mandant auf der Firmendaten-Seite.
// Connects ONLY to the socket of the synthetic local MariaDB instance (tools/local-test/mariadb.sh).
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\{TenantCompanyContacts,TenantCompanyFieldError,TenantOfferResources,LegacyOfferResourceFilter,PermissionConflict};

function companyAssert(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
companyAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
companyAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only')->fetch();
companyAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && str_starts_with($server['version'],'10.11.'), 'Server is not the isolated local instance');
$database = 'weconnect_offer_company_create_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active')");
    foreach(['tenant-foundation.sql','tenant-registry-administration.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file) {
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    }
    $pdo->exec('INSERT INTO tenant_registry_administrators VALUES(1)');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active INT)');
    // Production structure of offer_companies (SHOW CREATE TABLE, 16.11.2026), reduced to the columns used here.
    $signature=implode(',',array_map(static fn($key)=>'signature_'.$key.' TEXT NULL',TenantCompanyContacts::SIGNATURE));
    $pdo->exec('CREATE TABLE offer_companies(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(190) NOT NULL,number_prefix VARCHAR(20) NOT NULL,service_scope VARCHAR(30) NOT NULL DEFAULT "all",letterhead_path VARCHAR(500) NULL,sender_address VARCHAR(500) NULL,'.$signature.',is_default TINYINT(1) NOT NULL DEFAULT 0,is_active TINYINT(1) NOT NULL DEFAULT 1,sort_order INT NOT NULL DEFAULT 100,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,UNIQUE KEY uq_offer_companies_prefix(number_prefix)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offer_companies(id,name,number_prefix,service_scope,is_default,created_at,updated_at) VALUES(1,'Wenzel Logistics GmbH','WEL','all',1,NOW(),NOW()),(2,'WeCombi GmbH','WEC','intermodal',0,NOW(),NOW())");
    $pdo->exec('CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT,offer_company_id INT)');
    foreach(['349_tenant_company_contacts.sql'] as $migration) foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/'.$migration)) as $sql)$pdo->exec($sql);
    $pdo->exec('CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(40) NOT NULL,resource_id INT UNSIGNED NOT NULL,owner_tenant_id INT UNSIGNED NOT NULL,PRIMARY KEY(resource_kind,resource_id)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE tenant_offer_resource_grants(resource_kind VARCHAR(40) NOT NULL,resource_id INT UNSIGNED NOT NULL,tenant_id INT UNSIGNED NOT NULL,PRIMARY KEY(resource_kind,resource_id,tenant_id)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO tenant_offer_resources VALUES('company',1,1)");
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/350_wecombi_company_assignment.sql')) as $sql)$pdo->exec($sql);
    $tenants=$pdo->query('SELECT id,code FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $other=(int)array_search('globalmind',$tenants,true);$wenzel=(int)array_search('wenzel',$tenants,true);
    companyAssert($other>0 && $wenzel>0,'Fixture tenants missing');
    $service=new TenantCompanyContacts($pdo);
    $fails=static function(callable $fn,string $type,?string $field=null):void{try{$fn();}catch(Throwable $e){if($e instanceof $type&&($field===null||$e->field===$field))return;throw $e;}throw new RuntimeException('Expected '.$type.' '.$field);};
    $count=static fn():int=>(int)$pdo->query('SELECT COUNT(*) FROM offer_companies')->fetchColumn();
    $base=['central'=>['company_name'=>'GlobalMind GmbH'],'branches'=>[],'pdf_title'=>'Firmenkontakt','page_break_mode'=>'none'];

    companyAssert($service->companies($other)===[],'Fixture: tenant already has a company');
    // Empty input: nothing created, other data saved as before.
    $service->save(1,$other,0,$base+['new_company'=>['name'=>' ','prefix'=>'','scope'=>'all']]);
    companyAssert($count()===2 && $service->load($other)['revision']===1,'Empty new company changed companies');
    // Field errors, before any write.
    $rev=$service->load($other)['revision'];
    $fails(fn()=>$service->save(1,$other,$rev,$base+['new_company'=>['name'=>'GlobalMind GmbH','prefix'=>'','scope'=>'all']]),TenantCompanyFieldError::class,'prefix');
    $fails(fn()=>$service->save(1,$other,$rev,$base+['new_company'=>['name'=>'','prefix'=>'GM','scope'=>'all']]),TenantCompanyFieldError::class,'name');
    $fails(fn()=>$service->save(1,$other,$rev,$base+['new_company'=>['name'=>'GlobalMind GmbH','prefix'=>'G M!','scope'=>'all']]),TenantCompanyFieldError::class,'prefix');
    $fails(fn()=>$service->save(1,$other,$rev,$base+['new_company'=>['name'=>'GlobalMind GmbH','prefix'=>'GM','scope'=>'ltl']]),TenantCompanyFieldError::class,'scope');
    $fails(fn()=>$service->save(1,$other,$rev,$base+['new_company'=>['name'=>'GlobalMind GmbH','prefix'=>'wel','scope'=>'all']]),TenantCompanyFieldError::class,'prefix');
    $fails(fn()=>$service->save(1,$other,$rev,$base+['new_company'=>['name'=>'X','prefix'=>'GM','extra'=>'1']]),InvalidArgumentException::class);
    $fails(fn()=>$service->save(1,$other,$rev,$base+['new_company'=>'GM']),InvalidArgumentException::class);
    companyAssert($count()===2 && $service->load($other)['revision']===$rev,'Rejected input wrote data');
    // No permission (no sysadmin, no registry administrator).
    $fails(fn()=>$service->save(2,$other,$rev,$base+['new_company'=>['name'=>'GlobalMind GmbH','prefix'=>'GM','scope'=>'all']]),DomainException::class);
    companyAssert($count()===2,'Unauthorised actor created a company');
    // Stale form.
    $fails(fn()=>$service->save(1,$other,$rev-1,$base+['new_company'=>['name'=>'GlobalMind GmbH','prefix'=>'GM','scope'=>'all']]),PermissionConflict::class);
    companyAssert($count()===2,'Stale form created a company');
    // Audit failure rolls the creation back.
    $pdo->exec("CREATE TRIGGER company_audit_failure BEFORE INSERT ON tenant_company_contact_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test audit failure'");
    $fails(fn()=>$service->save(1,$other,$rev,$base+['new_company'=>['name'=>'GlobalMind GmbH','prefix'=>'GM','scope'=>'all']]),PDOException::class);
    $pdo->exec('DROP TRIGGER company_audit_failure');
    companyAssert($count()===2 && (int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_resources")->fetchColumn()===1,'Audit failure left a company or ownership');
    // Success: lower-case prefix normalised, owned by the tenant only.
    $service->save(1,$other,$rev,$base+['new_company'=>['name'=>'  GlobalMind   GmbH ','prefix'=>' gm-1 ','scope'=>'intermodal']]);
    $row=$pdo->query("SELECT * FROM offer_companies WHERE number_prefix='GM-1'")->fetch();
    companyAssert(is_array($row) && $row['name']==='GlobalMind GmbH' && $row['service_scope']==='intermodal' && (int)$row['is_active']===1 && (int)$row['is_default']===0,'Company not created as entered');
    $id=(int)$row['id'];
    companyAssert((int)$pdo->query("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='company' AND resource_id=".$id)->fetchColumn()===$other,'Ownership missing');
    companyAssert((int)$pdo->query('SELECT tenant_id FROM tenant_company_identity_assignments WHERE company_id='.$id)->fetchColumn()===$other,'Identity assignment missing');
    companyAssert(array_map('intval',array_column($service->companies($other),'id'))===[$id],'Company not listed for its tenant');
    companyAssert(!in_array($id,array_map('intval',array_column($service->companies($wenzel),'id')),true),'Company leaked to legacy owner');
    $resources=new TenantOfferResources($pdo);
    companyAssert($resources->permitted($other,'company',$id) && !$resources->permitted($wenzel,'company',$id),'Offer resource rule wrong');
    $legacy=$pdo->query('SELECT c.id FROM offer_companies c WHERE 1=1'.LegacyOfferResourceFilter::condition($pdo,'company','c'))->fetchAll(PDO::FETCH_COLUMN);
    companyAssert(!in_array($id,array_map('intval',$legacy),true) && in_array(1,array_map('intval',$legacy),true),'Legacy path offers the new company or lost Wenzel');
    $audit=json_decode((string)$pdo->query('SELECT after_values FROM tenant_company_contact_audit ORDER BY id DESC LIMIT 1')->fetchColumn(),true);
    companyAssert(in_array($id,array_map('intval',array_column($audit['signatures'],'id')),true),'Audit does not record the new company');
    // Same prefix again (also from another tenant) is rejected.
    $rev=$service->load($other)['revision'];
    $fails(fn()=>$service->save(1,$wenzel,$service->load($wenzel)['revision'],$base+['new_company'=>['name'=>'Dup','prefix'=>'GM-1','scope'=>'all']]),TenantCompanyFieldError::class,'prefix');
    companyAssert($service->prefixes()===['GM-1','WEC','WEL'],'Prefix list wrong');
    // Saving without new company keeps everything.
    $service->save(1,$other,$rev,$base);
    companyAssert($count()===3,'Plain save changed companies');
    // Production connection AuditedPDO (active SQL audit): id of the new company via lastInsertIdForTable.
    $audited=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    companyAssert($audited->auditEnabled(),'Audit not active');
    $auditedService=new TenantCompanyContacts($audited);
    $auditedService->save(1,$wenzel,$auditedService->load($wenzel)['revision'],$base+['new_company'=>['name'=>'Wenzel Zweit GmbH','prefix'=>'WZ2','scope'=>'all']]);
    $newId=(int)$pdo->query("SELECT id FROM offer_companies WHERE number_prefix='WZ2'")->fetchColumn();
    companyAssert($newId>0 && (int)$pdo->query("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='company' AND resource_id=".$newId)->fetchColumn()===$wenzel,'AuditedPDO creation did not register the right company');
    companyAssert(in_array($newId,array_map('intval',array_column($service->companies($wenzel),'id')),true),'Legacy owner does not see its own new company');
    echo "Tenant offer company create: validation, permissions, stale form, audit rollback, ownership, isolation, legacy path and AuditedPDO passed.\n";
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); $pdo->exec('DROP DATABASE `'.$database.'`'); }
