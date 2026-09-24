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
$database = 'weconnect_company_contacts_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'locked')");
    foreach(['tenant-foundation.sql','tenant-registry-administration.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file) {
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    }
    $pdo->exec('INSERT INTO tenant_registry_administrators VALUES(1),(3)');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active INT)');
    $pdo->exec("INSERT INTO offer_settings VALUES('wenzel_company_contact_central_json','{\"company_name\":\"Legacy Wenzel\",\"uid\":\"AT-OLD\"}',1),('wenzel_company_contact_branches_json','[]',1),('wenzel_company_contact_pdf_title','Legacy PDF title',1)");
    $columns=implode(',',array_map(static fn($key)=>'signature_'.$key.' TEXT',App\Tenancy\TenantCompanyContacts::SIGNATURE));
    $pdo->exec('CREATE TABLE offer_companies(id INT UNSIGNED PRIMARY KEY,name VARCHAR(190),number_prefix VARCHAR(20),is_active INT,sender_address TEXT,'.$columns.')');
    $pdo->exec("INSERT INTO offer_companies(id,name,number_prefix,is_active,signature_uid) VALUES(10,'Offering company','WX',1,'AT-SIG')");
    $pdo->exec('CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT,offer_company_id INT)');
    $pdo->exec('INSERT INTO offers VALUES(10,1,10),(20,2,10),(30,NULL,10)');
    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/349_tenant_company_contacts.sql');
    $migrate=static function()use($pdo,$migration):void{foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);};
    $migrate();$service=new App\Tenancy\TenantCompanyContacts($pdo);
    $fails=static function(callable $fn,string $type):void{try{$fn();}catch(Throwable $e){if($e instanceof $type)return;throw $e;}throw new RuntimeException('Expected '.$type);};
    repairAssert($service->load(1)['central']['uid']==='AT-OLD','Legacy contact lost');
    repairAssert($service->load(1)['pdf_title']==='Legacy PDF title','Legacy PDF title lost');
    repairAssert($service->load(2)['central']['company_name']==='' && $service->companies(2)===[],'Wenzel data leaked to other tenant');
    $input=['central'=>['company_name'=>'Other GmbH','uid'=>'OTHER','country'=>'Österreich','legal_notes'=>"Line 1\nLine 2"],'branches'=>[['name'=>'Branch','city'=>'Graz']], 'pdf_title'=>'Other contact','page_break_mode'=>'before'];
    $fails(fn()=>$service->save(2,2,0,$input),DomainException::class);
    $fails(fn()=>$service->save(3,2,0,$input),DomainException::class);
    $service->save(1,2,0,$input);
    repairAssert($service->load(2)['central']['legal_notes']==="Line 1\nLine 2",'Multiline content lost');
    $fails(fn()=>$service->save(1,2,0,$input),App\Tenancy\PermissionConflict::class);
    $fails(fn()=>$service->save(1,2,1,$input+['company_signature'=>[10=>['uid'=>'INJECT']]]),DomainException::class);
    $sig=$service->signatureValues(['id'=>20],['company_uid'=>'WRONG','logo_url'=>'WRONG']);
    repairAssert($sig['company_uid']==='OTHER' && $sig['logo_url']==='' && $sig['company']==='Other GmbH','Signature used shared or global company');
    repairAssert($service->signatureValues(['id'=>10],[])['company_uid']==='AT-SIG','Wenzel offering signature lost');
    $fails(fn()=>$service->tenantForOffer(['id'=>30]),DomainException::class);
    $fails(fn()=>$service->tenantForOffer(['tenant_id'=>0]),DomainException::class);
    $pdo->exec("CREATE TRIGGER contact_audit_failure BEFORE INSERT ON tenant_company_contact_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test audit failure'");
    $changed=$input;$changed['central']['company_name']='Must rollback';
    $fails(fn()=>$service->save(1,2,1,$changed),PDOException::class);
    repairAssert($service->load(2)['central']['company_name']==='Other GmbH' && $service->load(2)['revision']===1,'Audit failure did not roll back');
    $pdo->exec('DROP TRIGGER contact_audit_failure');
    $input['company_signature']=[10=>['uid'=>'UPDATED']];
    $service->save(1,1,1,$input);
    repairAssert($service->signatureValues(['id'=>10],[])['company_uid']==='UPDATED','Tenant signature not updated');
    repairAssert($pdo->query('SELECT signature_uid FROM offer_companies WHERE id=10')->fetchColumn()==='AT-SIG','Shared signature changed');
    $migrate();repairAssert($service->load(1)['central']['company_name']==='Other GmbH' && $service->load(1)['pdf_title']==='Other contact','Repeated migration reset saved data');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    repairAssert(App\Services\OfferContactDataService::companyData(['id'=>20])['central']['uid']==='OTHER','Runtime contact did not resolve offer tenant');
    repairAssert(App\Services\OfferContactDataService::companyPdfSettings(['id'=>20])['title']==='Other contact','Runtime PDF settings did not resolve tenant');
    repairAssert(App\Services\OfferCompanySignatureService::values($pdo,['id'=>20],['company_uid'=>'GLOBAL'])['company_uid']==='OTHER','Runtime signature leaked global value');
    $fails(fn()=>App\Services\OfferContactDataService::saveCompany([],[]),DomainException::class);
    $fails(fn()=>App\Services\OfferCompanyService::saveSignatureSettings($pdo,[]),DomainException::class);
    $pdo->exec("INSERT INTO offer_companies(id,name,number_prefix,is_active,signature_uid) VALUES(11,'WeCombi GmbH','WC',1,'WC-UID')");
    $migrate(); // Models the historical initial Wenzel assignment.
    $pdo->exec("CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(40),resource_id INT,owner_tenant_id INT)");
    $pdo->exec("CREATE TABLE tenant_offer_resource_grants(resource_kind VARCHAR(40),resource_id INT,tenant_id INT)");
    $pdo->exec("INSERT INTO tenant_offer_resources VALUES('company',11,1)");
    $separate=static function()use($pdo):void {foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/350_wecombi_company_assignment.sql')) as $sql)$pdo->exec($sql);};
    $beforeRevision=$service->load(1)['revision'];$separate();
    repairAssert(!in_array(11,array_map('intval',array_column($service->companies(1),'id')),true),'WeCombi still appears under Wenzel via legacy resources');
    repairAssert(in_array(11,array_map('intval',array_column($service->companies(3),'id')),true),'WeCombi own assignment missing');
    repairAssert($service->load(3)['central']['company_name']==='WeCombi GmbH' && $service->load(3)['central']['uid']==='WC-UID','WeCombi identity lost');
    repairAssert($service->load(1)['revision']===$beforeRevision+1,'Open source form not invalidated');
    $fails(fn()=>$service->save(1,1,$beforeRevision,$input),App\Tenancy\PermissionConflict::class);
    $bad=$input;$bad['company_signature']=[11=>['uid'=>'WRONG']];
    $fails(fn()=>$service->save(1,1,$service->load(1)['revision'],$bad),DomainException::class);
    $pdo->exec("UPDATE tenant_company_signatures SET values_json=JSON_OBJECT('uid','WC-EDITED') WHERE tenant_id=3 AND company_id=11");
    $separate();repairAssert($service->signatureValues(['tenant_id'=>3,'offer_company_id'=>11],[])['company_uid']==='WC-EDITED','Repeated migration reset WeCombi edit');
    repairAssert($service->load(1)['revision']===$beforeRevision+1,'Repeated migration invalidated source again');
    repairAssert((int)$pdo->query('SELECT tenant_id FROM offers WHERE id=10')->fetchColumn()===1,'Historical offer moved');
    $pdo->exec('DELETE FROM tenant_registry_administrators WHERE user_id=1');
    $fails(fn()=>$service->save(1,2,1,$input),DomainException::class);
    echo "Tenant company contacts: migration, isolation, legacy preservation, signatures, permissions, conflicts, audit rollback and revocation passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
