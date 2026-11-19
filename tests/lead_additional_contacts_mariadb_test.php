<?php
declare(strict_types=1);
// Nutzerauftrag 16.11.2026: mehrere Ansprechpartner je Lead (Migration 505, LeadContactService).
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\{LeadContactService,LeadChangeSnapshotService};
function checkLeadContacts(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function failsLeadContacts(callable $fn, string $type): void {
    try { $fn(); } catch (Throwable $e) { if ($e instanceof $type) return; throw $e; }
    throw new RuntimeException('Expected '.$type);
}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
checkLeadContacts(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Wrong local runtime');
checkLeadContacts(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
checkLeadContacts(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not isolated synthetic database');
$db='weconnect_lead_contacts_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$db.'`');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NULL,event_type VARCHAR(100) NOT NULL,entity_type VARCHAR(100) NULL,entity_id VARCHAR(100) NULL,ip_address VARCHAR(45) NULL,user_agent TEXT NULL,old_data LONGTEXT NULL,new_data LONGTEXT NULL,message TEXT NULL,created_at DATETIME NOT NULL) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE customers(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(190) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("CREATE TABLE customer_contacts(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,title VARCHAR(50) NULL,first_name VARCHAR(100) NULL,last_name VARCHAR(100) NULL,position VARCHAR(100) NULL,department VARCHAR(100) NULL,email VARCHAR(255) NULL,phone VARCHAR(50) NULL,mobile VARCHAR(50) NULL,status ENUM('active','inactive','archived') NOT NULL DEFAULT 'active') ENGINE=InnoDB");
    $pdo->exec('CREATE TABLE leads(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,customer_contact_id INT UNSIGNED NULL,subject VARCHAR(255) NOT NULL,tenant_id INT UNSIGNED NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO customers VALUES(1,'Alpha'),(2,'Beta')");
    $pdo->exec("INSERT INTO customer_contacts(id,customer_id,first_name,last_name,email) VALUES(11,1,'Anna','Ast','anna@example.test'),(12,1,'Bernd','Berg','bernd@example.test'),(13,1,'Paula','Pilz','paula@example.test'),(21,2,'Fremd','Kontakt','fremd@example.test')");
    $pdo->exec("INSERT INTO leads(id,customer_id,customer_contact_id,subject,tenant_id) VALUES(1,1,11,'Lead A',1),(2,1,NULL,'Folgelead',1),(3,2,21,'Lead B',1)");
    $before=$pdo->query('SELECT * FROM leads ORDER BY id')->fetchAll();

    checkLeadContacts(!LeadContactService::enabled($pdo),'Table must not exist before migration');
    checkLeadContacts(LeadContactService::additionalIds($pdo,1)===[] && LeadContactService::namesForLeads($pdo,[1])===[],'Without migration nothing changes');
    LeadContactService::replace($pdo,1,11,[12],1);

    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/505_lead_additional_contacts.sql');
    foreach ([1,2] as $run) foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    checkLeadContacts($pdo->query('SELECT * FROM leads ORDER BY id')->fetchAll()===$before,'Migration changed existing leads');
    checkLeadContacts(LeadContactService::enabled($pdo),'Table missing after migration');
    checkLeadContacts((int)$pdo->query('SELECT COUNT(*) FROM lead_contacts')->fetchColumn()===0,'Migration must not backfill');

    // Formularwerte
    checkLeadContacts(LeadContactService::postedIds([])===[] && LeadContactService::postedIds(['additional_contact_ids'=>'5'])===[],'Missing/scalar input');
    checkLeadContacts(LeadContactService::postedIds(['additional_contact_ids'=>['12','12','x','0','-3',['9'],'13']])===[12,13],'Posted ids not cleaned');
    failsLeadContacts(fn()=>LeadContactService::postedIds(['additional_contact_ids'=>array_map('strval',range(1,21))]),DomainException::class);
    checkLeadContacts(!LeadContactService::posted([]) && LeadContactService::posted(['additional_contacts_present'=>'1']),'Marker');
    checkLeadContacts(LeadContactService::normalize(11,[12,11,13])===[11,[12,13]],'Primary duplicated');
    checkLeadContacts(LeadContactService::normalize(0,[12,13])===[12,[13]],'First additional must become primary');
    checkLeadContacts(LeadContactService::normalize(0,[])===[0,[]],'Empty selection');

    // Kundenbezug
    LeadContactService::validate($pdo,1,[12,13]);
    failsLeadContacts(fn()=>LeadContactService::validate($pdo,1,[12,21]),DomainException::class);
    failsLeadContacts(fn()=>LeadContactService::validate($pdo,1,[999]),DomainException::class);
    failsLeadContacts(fn()=>LeadContactService::validate($pdo,0,[12]),DomainException::class);

    // Speichern, Reihenfolge, Hauptansprechpartner nie doppelt
    $snapshot=LeadChangeSnapshotService::snapshot($pdo,1);
    LeadContactService::replace($pdo,1,11,[13,11,12],7);
    checkLeadContacts(LeadContactService::additionalIds($pdo,1)===[13,12],'Order or primary exclusion wrong');
    checkLeadContacts(LeadChangeSnapshotService::changed($pdo,1,$snapshot),'Snapshot must detect contact change');
    $snapshot=LeadChangeSnapshotService::snapshot($pdo,1);
    LeadContactService::replace($pdo,1,11,[13,12],7);
    checkLeadContacts(!LeadChangeSnapshotService::changed($pdo,1,$snapshot),'Unchanged save must not count as change');
    checkLeadContacts((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='lead.contacts.updated' AND entity_id='1'")->fetchColumn()===1,'Audit only on actual change');
    $audit=json_decode((string)$pdo->query("SELECT new_data FROM audit_logs WHERE event_type='lead.contacts.updated'")->fetchColumn(),true);
    checkLeadContacts($audit===['before'=>[],'after'=>[13,12]],'Audit before/after');

    // Anzeige und Suche
    $names=LeadContactService::namesForLeads($pdo,[1,2,3]);
    checkLeadContacts($names===[1=>['Paula Pilz','Bernd Berg']],'Names per lead');
    $details=LeadContactService::additionalContacts($pdo,1,1);
    checkLeadContacts(array_column($details,'id')===[13,12] && $details[1]['email']==='bernd@example.test','Detail rows');
    checkLeadContacts(LeadContactService::additionalContacts($pdo,1,2)===[],'Foreign customer must not reveal contacts');
    $condition=LeadContactService::searchCondition($pdo,'l',':n',':e');
    $search=$pdo->prepare('SELECT l.id FROM leads l WHERE '.$condition.' ORDER BY l.id');
    $search->execute([':n'=>'%pilz%',':e'=>'%pilz%']);checkLeadContacts($search->fetchAll(PDO::FETCH_COLUMN)===[1],'Search by name');
    $search->execute([':n'=>'%nothing%',':e'=>'%bernd@%']);checkLeadContacts($search->fetchAll(PDO::FETCH_COLUMN)===[1],'Search by email');
    $search->execute([':n'=>'%anna%',':e'=>'%anna%']);checkLeadContacts($search->fetchAll(PDO::FETCH_COLUMN)===[],'Primary is not in additional table');

    // Folgelead übernimmt alle weiteren Ansprechpartner des Unternehmens
    LeadContactService::copy($pdo,1,2,7);
    checkLeadContacts(LeadContactService::additionalIds($pdo,2)===[13,12],'Follow-up copy');
    $pdo->exec('UPDATE leads SET customer_contact_id=13 WHERE id=2');
    LeadContactService::copy($pdo,1,2,7);
    checkLeadContacts(LeadContactService::additionalIds($pdo,2)===[12],'Copy must not duplicate the primary');
    LeadContactService::copy($pdo,1,3,7);
    checkLeadContacts(LeadContactService::additionalIds($pdo,3)===[],'Copy must not cross customers');

    // Unternehmenswechsel ohne Neuauswahl: Altzuordnungen werden nicht angezeigt
    $pdo->exec('UPDATE leads SET customer_id=2 WHERE id=1');
    checkLeadContacts(LeadContactService::namesForLeads($pdo,[1])===[] && LeadContactService::additionalContacts($pdo,1,2)===[],'Stale contacts of former customer visible');
    $pdo->exec('UPDATE leads SET customer_id=1 WHERE id=1');

    // Löschen eines Kontakts oder Leads entfernt die Zuordnung
    $pdo->exec('DELETE FROM customer_contacts WHERE id=13');
    checkLeadContacts(LeadContactService::additionalIds($pdo,1)===[12],'Contact delete must cascade');
    $pdo->exec('DELETE FROM leads WHERE id=2');
    checkLeadContacts((int)$pdo->query('SELECT COUNT(*) FROM lead_contacts WHERE lead_id=2')->fetchColumn()===0,'Lead delete must cascade');
    failsLeadContacts(fn()=>$pdo->exec('INSERT INTO lead_contacts(lead_id,customer_contact_id,sort_order,created_at) VALUES(1,12,9,NOW())'),PDOException::class);
    echo "Lead additional contacts: migration repeatable, normalize, customer validation, order, audit, snapshot, list/detail/search, follow-up copy and cascades passed.\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
