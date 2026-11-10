<?php
declare(strict_types=1);

// Angebotsgültigkeit „bis auf Widerruf“: Migration 489 und Einstellungen je anbietendem Unternehmen.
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
$database = 'weconnect_validity_revocation_test_'.bin2hex(random_bytes(6));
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
    $migrate();
    $pdo->exec('ALTER TABLE offers ADD COLUMN valid_until DATE NULL');
    $pdo->exec("INSERT INTO offer_companies(id,name,number_prefix,is_active) VALUES(11,'Fremde Firma','FF',1)");
    $pdo->exec("INSERT INTO tenant_company_signatures(tenant_id,company_id,values_json) VALUES(2,11,'{}')");
    $service=new App\Tenancy\TenantCompanyContacts($pdo);
    $fails=static function(callable $fn,string $type):void{try{$fn();}catch(Throwable $e){if($e instanceof $type)return;throw $e;}throw new RuntimeException('Expected '.$type);};
    $input=['central'=>['company_name'=>'Wenzel'],'branches'=>[],'pdf_title'=>'Firmenkontakt','page_break_mode'=>'none'];
    $validity=['present'=>'1','enabled'=>'1','default'=>'1','label'=>'Widerruf','text'=>'Widerruf bei veränderter Marktlage vorbehalten'];
    // Vor der Migration: Einstellungen werden abgelehnt, ohne Teilspeicherung.
    repairAssert(!App\Services\OfferValidityRevocation::companyReady($pdo),'Spalten vor Migration erkannt');
    $fails(fn()=>$service->save(1,1,$service->load(1)['revision'],$input+['company_validity'=>[10=>$validity]]),DomainException::class);
    $migration489=file_get_contents(dirname(__DIR__).'/_database/migrations/489_offer_validity_revocable.sql');
    $apply=static function()use($pdo,$migration489):void{foreach(MigrationRunner::splitStatements($migration489) as $sql)$pdo->exec($sql);App\Core\DatabaseSchema::forget($pdo);};
    $pdo->exec('INSERT INTO offers(id,tenant_id,offer_company_id,valid_until) VALUES(40,1,10,\'2027-12-31\')');
    $apply();$apply();
    $columns=$pdo->query("SELECT COLUMN_NAME,COLUMN_DEFAULT,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='offers' AND COLUMN_NAME='valid_until_revocable') OR (TABLE_NAME='offer_companies' AND COLUMN_NAME LIKE 'validity_revocable_%')) ORDER BY COLUMN_NAME")->fetchAll();
    repairAssert(count($columns)===5,'Migration 489 unvollständig: '.json_encode($columns));
    repairAssert((int)$pdo->query('SELECT valid_until_revocable FROM offers WHERE id=40')->fetchColumn()===0 && $pdo->query('SELECT valid_until FROM offers WHERE id=40')->fetchColumn()==='2027-12-31','Bestehendes Angebot verändert');
    repairAssert($pdo->query('SELECT CONCAT(validity_revocable_enabled,validity_revocable_default,IFNULL(validity_revocable_label,\'-\'),IFNULL(validity_revocable_text,\'-\')) FROM offer_companies WHERE id=10')->fetchColumn()==='00--','Firmenstandard nicht neutral');
    repairAssert(App\Services\OfferValidityRevocation::companyReady($pdo) && App\Services\OfferValidityRevocation::offerReady($pdo),'Spalten nach Migration nicht erkannt');
    // Speichern durch Registry-Administrator, Audit enthält vorher/nachher.
    $auditBefore=(int)$pdo->query('SELECT COUNT(*) FROM tenant_company_contact_audit')->fetchColumn();
    $service->save(1,1,$service->load(1)['revision'],$input+['company_validity'=>[10=>$validity]]);
    $row=$pdo->query('SELECT validity_revocable_enabled e,validity_revocable_default d,validity_revocable_label l,validity_revocable_text t FROM offer_companies WHERE id=10')->fetch();
    repairAssert((int)$row['e']===1&&(int)$row['d']===1&&$row['l']==='Widerruf'&&$row['t']==='Widerruf bei veränderter Marktlage vorbehalten','Einstellung nicht gespeichert');
    $audit=$pdo->query('SELECT before_values,after_values FROM tenant_company_contact_audit ORDER BY id DESC LIMIT 1')->fetch();
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_company_contact_audit')->fetchColumn()===$auditBefore+1 && str_contains($audit['after_values'],'"validity_revocable_enabled":1') && str_contains($audit['before_values'],'"validity_revocable_enabled":0'),'Audit ohne Gültigkeitseinstellung');
    repairAssert(App\Services\OfferValidityRevocation::pdfRow($pdo,['valid_until_revocable'=>1,'offer_company_id'=>10],'annual')===['Widerruf','Widerruf bei veränderter Marktlage vorbehalten'],'PDF-Zeile liest Einstellung nicht');
    repairAssert(App\Services\OfferValidityRevocation::listTexts($pdo,[['id'=>40,'offer_company_id'=>10,'valid_until_revocable'=>1]])===[40=>'Widerruf bei veränderter Marktlage vorbehalten'],'Listentext');
    // Altes, vor dem Deployment geöffnetes Formular ohne Gültigkeitsfelder ändert nichts.
    $service->save(1,1,$service->load(1)['revision'],$input);
    repairAssert((int)$pdo->query('SELECT validity_revocable_enabled FROM offer_companies WHERE id=10')->fetchColumn()===1,'Altes Formular hat Einstellung zurückgesetzt');
    // Haken entfernt -> 0; leere Texte -> NULL (Standardtext).
    $service->save(1,1,$service->load(1)['revision'],$input+['company_validity'=>[10=>['present'=>'1','label'=>'','text'=>'']]]);
    repairAssert($pdo->query('SELECT CONCAT(validity_revocable_enabled,validity_revocable_default,IFNULL(validity_revocable_label,\'-\'),IFNULL(validity_revocable_text,\'-\')) FROM offer_companies WHERE id=10')->fetchColumn()==='00--','Abwahl nicht gespeichert');
    // Fremdes Unternehmen eines anderen Mandanten: abgelehnt, nichts geschrieben.
    $fails(fn()=>$service->save(1,1,$service->load(1)['revision'],$input+['company_validity'=>[11=>$validity]]),DomainException::class);
    repairAssert((int)$pdo->query('SELECT validity_revocable_enabled FROM offer_companies WHERE id=11')->fetchColumn()===0,'Fremdes Unternehmen geändert');
    // Ungültige Eingaben.
    $fails(fn()=>$service->save(1,1,$service->load(1)['revision'],$input+['company_validity'=>[10=>['text'=>str_repeat('x',256)]]]),InvalidArgumentException::class);
    $fails(fn()=>$service->save(1,1,$service->load(1)['revision'],$input+['company_validity'=>['x'=>$validity]]),InvalidArgumentException::class);
    // Auditfehler rollt Gültigkeitseinstellung zurück.
    $pdo->exec("CREATE TRIGGER contact_audit_failure BEFORE INSERT ON tenant_company_contact_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test audit failure'");
    $fails(fn()=>$service->save(1,1,$service->load(1)['revision'],$input+['company_validity'=>[10=>$validity]]),PDOException::class);
    repairAssert((int)$pdo->query('SELECT validity_revocable_enabled FROM offer_companies WHERE id=10')->fetchColumn()===0,'Auditfehler nicht zurückgerollt');
    $pdo->exec('DROP TRIGGER contact_audit_failure');
    // Gesperrter Registry-Administrator und Benutzer ohne Recht.
    $fails(fn()=>$service->save(3,1,$service->load(1)['revision'],$input+['company_validity'=>[10=>$validity]]),DomainException::class);
    $fails(fn()=>$service->save(2,1,$service->load(1)['revision'],$input+['company_validity'=>[10=>$validity]]),DomainException::class);
    repairAssert((int)$pdo->query('SELECT validity_revocable_enabled FROM offer_companies WHERE id=10')->fetchColumn()===0,'Unberechtigte Änderung gespeichert');
    echo "Offer validity revocation (MariaDB): migration 489 repeatable/additive, settings save, tenant boundary, audit, rollback, old forms and permissions passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
