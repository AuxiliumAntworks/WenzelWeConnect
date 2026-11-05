<?php
declare(strict_types=1);
// Globaler Sysadmin-Schalter „Intermodal-Firmensperre“ (Nutzerauftrag 05.11.2026), synthetische SQLite-Daten.
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\{IntermodalCompanyLockOverride as Lock, OfferCompanyService, OfferCompanyRuleViolation};
$_ENV['TENANT_WORKSPACE_UI']='0';
$pdo=mailFixture();
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_settings(setting_key VARCHAR(150) PRIMARY KEY,setting_value TEXT,setting_type VARCHAR(20),label TEXT,description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME)');
$pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20),device_authentication_required INT)');
$pdo->exec("INSERT INTO users VALUES(1,'active',0),(2,'active',0),(3,'active',0),(4,'locked',0)");
$pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))');
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','System'),(2,'superadmin','Superadmin')");
$pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT)');
$pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,2),(4,1)');
$pdo->exec('CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(150),entity_type VARCHAR(100),entity_id VARCHAR(150),new_data TEXT,created_at DATETIME)');
$pdo->exec('CREATE TABLE offer_block_instances(id INT PRIMARY KEY,offer_id INT,block_code VARCHAR(100),group_code VARCHAR(100),structure_area VARCHAR(100),data_json TEXT,is_enabled INT)');
$pdo->exec("INSERT INTO offer_block_instances VALUES(1,7,'intermodal.delivery','intermodal_delivery','intermodal_delivery','{}',1),(2,8,'freight.matrix','freight','freight','{}',1)");
$intermodalRows=[['block_code'=>'intermodal.delivery','group_code'=>'intermodal_delivery','structure_area_key'=>'intermodal_delivery']];
$mixedRows=[['block_code'=>'intermodal.delivery'],['block_code'=>'freight.matrix','group_code'=>'freight']];
$blocked=static function(callable $fn,string $part):void{
    try{$fn();}catch(OfferCompanyRuleViolation $e){mailCheck(str_contains($e->getMessage(),$part),'Erwartete Meldung: '.$part);return;}
    throw new RuntimeException('Sperre wurde nicht ausgelöst: '.$part);
};

// Standard: gesperrt (fail closed), ohne Schalterwert.
mailSame(false,Lock::lifted($pdo),'Standard ist gesperrt');
$blocked(fn()=>OfferCompanyService::assertServiceScopeAllowsRows('all',$intermodalRows,$pdo),'ausschließlich über eine dafür konfigurierte Intermodal-Firma');
$blocked(fn()=>OfferCompanyService::assertCompanyChangeAllowed($pdo,7,['service_scope'=>'all']),'ausschließlich');

// Nur aktive Sysadmins in eigener Rollenansicht; Superadmin, normaler Benutzer, gesperrtes Konto abgewiesen.
foreach([2,3,4] as $actor){mailThrows(fn()=>Lock::save($pdo,$actor,'1','0',[]),'Nur ein aktiver Sysadmin');}
foreach([['superadmin_view_role_id'=>2],['superadmin_impersonation_origin_user_id'=>1]] as $session){mailThrows(fn()=>Lock::save($pdo,1,'1','0',$session),'Nur ein aktiver Sysadmin');}
foreach([null,[],1,'yes'] as $value){mailThrows(fn()=>Lock::save($pdo,1,$value,'0',[]),'gültigen Wert');}
mailSame(false,Lock::lifted($pdo),'Abgewiesene Versuche ändern nichts');
mailSame(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'Kein Audit ohne Änderung');

// Sysadmin hebt auf: Intermodal bei Standardfirma erlaubt (Bausteine, Firmenwechsel, PDF/Versand nutzen dieselbe Prüfung).
Lock::save($pdo,1,'1','0',[]);
mailSame(true,Lock::lifted($pdo),'Speichern und erneutes Laden: aufgehoben');
$audit=$pdo->query('SELECT user_id,event_type,entity_id,new_data FROM audit_logs')->fetchAll();
mailSame(1,count($audit),'Änderung protokolliert');
mailSame('settings.intermodal_company_lock.changed',$audit[0]['event_type'],'Audit-Ereignis');
mailSame(['lifted_before'=>0,'lifted_after'=>1],json_decode($audit[0]['new_data'],true),'Audit vorher/nachher');
OfferCompanyService::assertServiceScopeAllowsRows('all',$intermodalRows,$pdo);
OfferCompanyService::assertCompanyChangeAllowed($pdo,7,['service_scope'=>'all']);
// Ohne Verbindung (Altaufrufer) bleibt die Regel unverändert streng.
$blocked(fn()=>OfferCompanyService::assertServiceScopeAllowsRows('all',$intermodalRows),'ausschließlich');
// Gegenrichtung bleibt gesperrt.
$blocked(fn()=>OfferCompanyService::assertServiceScopeAllowsRows('intermodal',$mixedRows,$pdo),'dürfen nicht');
$blocked(fn()=>OfferCompanyService::assertCompanyChangeAllowed($pdo,8,['service_scope'=>'intermodal']),'dürfen nicht');
// Standardleistungen bei Standardfirma unverändert erlaubt.
OfferCompanyService::assertServiceScopeAllowsRows('all',[['block_code'=>'freight.matrix']],$pdo);

// Revisionskonflikt und No-op.
mailThrows(fn()=>Lock::save($pdo,1,'0','0',[]),'inzwischen geändert');
Lock::save($pdo,1,'1','1',[]);mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'Kein Doppel-Audit bei No-op');

// Rollenentzug wirkt sofort beim Schreiben.
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
mailThrows(fn()=>Lock::save($pdo,1,'0','1',[]),'Nur ein aktiver Sysadmin');
$pdo->exec('INSERT INTO user_roles VALUES(1,1)');

// Ungültige/inaktive Werte sperren (fail closed).
$pdo->exec("UPDATE offer_settings SET setting_value='yes' WHERE setting_key='".Lock::KEY."'");mailSame(false,Lock::lifted($pdo),'Ungültiger Wert sperrt');
$pdo->exec("UPDATE offer_settings SET setting_value='1',is_active=0 WHERE setting_key='".Lock::KEY."'");mailSame(false,Lock::lifted($pdo),'Inaktiver Wert sperrt');
Lock::save($pdo,1,'1','0',[]);mailSame(true,Lock::lifted($pdo),'Ausdrückliches Speichern reaktiviert');
Lock::save($pdo,1,'0','1',[]);mailSame(false,Lock::lifted($pdo),'Wieder gesperrt');
$blocked(fn()=>OfferCompanyService::assertServiceScopeAllowsRows('all',$intermodalRows,$pdo),'ausschließlich');

// Fehlgeschlagenes Audit rollt die Änderung zurück.
$pdo->exec('DROP TABLE audit_logs');
mailThrows(fn()=>Lock::save($pdo,1,'1','0',[]),'audit_logs');mailSame(false,Lock::lifted($pdo),'Audit-Fehler hebt Sperre nicht auf');
$pdo->exec('DROP TABLE offer_settings');mailSame(false,Lock::lifted($pdo),'Fehlender Einstellungsspeicher sperrt');

// Verdrahtung: alle Aufrufer übergeben die Verbindung; Controller prüft Sysadmin; Angebotsprüfung bleibt rot.
$root=dirname(__DIR__);
$service=(string)file_get_contents($root.'/app/Services/OfferCompanyService.php');
mailCheck(str_contains($service,'self::assertServiceScopeAllowsRows($scope, $rows, $pdo);'),'assertOfferBlocksAllowed liest Schalter');
mailCheck(str_contains($service,"\$blocks->fetchAll() ?: [], \$pdo);"),'assertCompanyChangeAllowed liest Schalter');
mailCheck(str_contains((string)file_get_contents($root.'/app/Services/MailOfferDraftService.php'),"assertServiceScopeAllowsRows((string)\$company['service_scope'],\$blocks,\$pdo)"),'Mail-Entwurf liest Schalter');
$controller=(string)file_get_contents($root.'/app/Http/Controller/IntermodalSettingsController.php');
mailCheck(preg_match("/'company_lock'\\) \\{\\s*if \\(!Auth::isSysadmin\\(\\) \\|\\| Auth::viewAsRoleId\\(\\) !== null \\|\\| Auth::isImpersonating\\(\\)\\)/",$controller)===1,'Controller prüft Sysadmin vor dem Speichern');
$validation=(string)file_get_contents($root.'/app/Services/OfferValidationService.php');
mailCheck(!str_contains($validation,'IntermodalCompanyLockOverride'),'Angebotsprüfung bleibt unabhängig vom Schalter');
echo 'intermodal company lock override tests passed'.PHP_EOL;
