<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Kundenbetreuer im PDF immer unter dem gepflegten Bereich „Vertrieb“.
// Echter Abfrageweg OfferContactAssignmentService::personsForPdf auf MariaDB (Fall Angebot 686 nachgestellt:
// Bereichsleitung im PDF aus, Kundenbetreuer mit Stammdatenbereich Lagerlogistik), Rückfall und Abfragezahl.
spl_autoload_register(static function(string $class): void {
    if(str_starts_with($class,'App\\')){ $p=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($p))require $p; }
});
use App\Services\OfferContactAssignmentService as Assign;
use App\Services\OfferContactDataService as Data;
use App\Services\OfferContactPdfService as Pdf;
use App\Services\OfferContactRoleService as Role;
use App\Services\OfferContactSchemaService as Schema;
use App\Core\DatabaseSchema;
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
$assert(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Invalid synthetic runtime path');
$assert(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolated runtime required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
$assert(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Socket-only synthetic database required');
$db='weconnect_contact_sales_area_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try{
    $pdo->exec('USE `'.$db.'`');
    // Produktive Definitionen (SHOW CREATE TABLE, 10.11.2026), auf die benötigten Spalten reduziert.
    $pdo->exec("CREATE TABLE wenzel_contact_roles (id int(10) unsigned NOT NULL AUTO_INCREMENT, code varchar(80) NOT NULL, name varchar(150) NOT NULL, sort_order int(10) unsigned NOT NULL DEFAULT 100, is_active tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY uq_wenzel_contact_roles_code (code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO wenzel_contact_roles(id,code,name,sort_order,is_active,created_at,updated_at) VALUES(1,'processor','Innendienst',40,1,NOW(),NOW()),(2,'sales','Kundenbetreuer',30,1,NOW(),NOW()),(1252,'dispatcher','Disposition',50,1,NOW(),NOW()),(1253,'area_lead','Bereichsleitung',20,1,NOW(),NOW()),(628,'dispo_lager','Disposition Lagerlogistik',40,0,NOW(),NOW())");
    $pdo->exec('CREATE TABLE wenzel_contact_departments(id INT UNSIGNED PRIMARY KEY,name VARCHAR(150) NOT NULL,sort_order INT NOT NULL DEFAULT 100,is_active TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO wenzel_contact_departments VALUES(5,'Lager Wien',10,1)");
    $pdo->exec('CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY,department_id INT UNSIGNED NULL,role_id INT UNSIGNED NULL,name VARCHAR(190) NOT NULL,first_name VARCHAR(120) NULL,last_name VARCHAR(120) NULL,role_title VARCHAR(180) NULL,function_title VARCHAR(180) NULL,email VARCHAR(190) NULL,phone VARCHAR(60) NULL,mobile VARCHAR(60) NULL,is_sales TINYINT NOT NULL DEFAULT 0,is_processor TINYINT NOT NULL DEFAULT 0,is_active TINYINT NOT NULL DEFAULT 1,show_on_pdf_default TINYINT NOT NULL DEFAULT 1,sort_order INT NOT NULL DEFAULT 100) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO wenzel_contacts(id,department_id,role_id,name,first_name,last_name,email,is_processor,is_sales) VALUES
        (11,5,1,'Ina Innen','Ina','Innen','ina@example.test',1,0),(12,5,2,'Kurt Betreuer','Kurt','Betreuer','kurt@example.test',0,1),
        (13,5,1252,'Dora Dispo','Dora','Dispo','dora@example.test',0,0),(14,5,NULL,'Lara Lager','Lara','Lager','lara@example.test',0,0),
        (15,5,NULL,'Leo Lager','Leo','Lager','leo@example.test',0,0),(16,5,628,'Alt Lagerlogistik','Alt','Lagerlogistik','alt@example.test',0,0)");
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,template_id INT NULL,contact_pdf_roles_json LONGTEXT NULL) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO offers(id) VALUES(1),(2),(3)');
    $pdo->exec('CREATE TABLE offer_blocks(id INT UNSIGNED PRIMARY KEY,name VARCHAR(190) NULL,code VARCHAR(190) NULL,block_type VARCHAR(60) NULL,config_json LONGTEXT NULL,group_code VARCHAR(80) NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offer_blocks(id,name,code) VALUES(45,'Tagespreise','daily.prices')");
    $pdo->exec('CREATE TABLE offer_block_instances(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,block_id INT UNSIGNED NULL,is_enabled TINYINT NOT NULL DEFAULT 1,sort_order INT NOT NULL DEFAULT 100,data_json LONGTEXT NULL) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO offer_block_instances(offer_id,block_id) VALUES(3,45)');
    $pdo->exec("CREATE TABLE offer_contact_assignments (id int(10) unsigned NOT NULL AUTO_INCREMENT, offer_id int(10) unsigned NOT NULL, contact_id int(10) unsigned NOT NULL, assignment_role enum('processor','sales','contact','signature','dispatcher','area_lead','mailbox') NOT NULL DEFAULT 'contact', show_on_offer tinyint(1) NOT NULL DEFAULT 1, sort_order int(11) NOT NULL DEFAULT 100, show_on_pdf tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, department_id int(10) unsigned DEFAULT NULL, PRIMARY KEY (id), UNIQUE KEY uq_offer_contact_role (offer_id,contact_id,assignment_role)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec('CREATE TABLE wenzel_contact_areas(id INT UNSIGNED PRIMARY KEY,name VARCHAR(150) NOT NULL,sort_order INT UNSIGNED NOT NULL DEFAULT 100,is_active TINYINT(1) NOT NULL DEFAULT 1,UNIQUE KEY uq_name(name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec("INSERT INTO wenzel_contact_areas VALUES(1,'Stückgut',10,1),(717,'Lagerlogistik',60,1)");
    $pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN area_id INT UNSIGNED NULL');DatabaseSchema::forget($pdo);
    $pdo->exec('UPDATE wenzel_contacts SET area_id=717 WHERE id=12');$pdo->exec('UPDATE wenzel_contacts SET area_id=1 WHERE id=11');
    $pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_offer,sort_order,show_on_pdf,created_at) VALUES(1,12,'sales',1,20,1,'2026-01-01'),(1,11,'processor',1,10,1,'2026-01-01')");
    $pdo->exec("UPDATE offers SET contact_pdf_roles_json='{\"area_lead\":0}' WHERE id=1");
    $byId=static function() use ($pdo): array {$out=[];foreach(Assign::personsForPdf($pdo,1,[],true) as $row)$out[$row['assignment_role'].':'.$row['id']]=[$row['area_name']??null,(int)($row['area_sort']??999)];ksort($out);return $out;};
    $groups=static function() use ($pdo): array {$out=[];foreach(Data::groupPersons(Assign::personsForPdf($pdo,1,[],true)) as $group)foreach($group['roles'] as $role)foreach($role['rows'] as $row)$out[(int)$row['id']]=$group['title'].'/'.$role['title'];return $out;};

    // 1. Ohne Bereich „Vertrieb“: bisheriges Verhalten (Stammdatenbereich).
    \App\Services\OfferContactSalesArea::forget();
    $assert($byId()===['processor:11'=>['Stückgut',10],'sales:12'=>['Lagerlogistik',60]],'Ausgangsverhalten verändert: '.json_encode($byId()));
    $assert($groups()[12]==='Lagerlogistik/Kundenbetreuer','Ausgangsgruppierung falsch');

    // 2. Mit aktivem Bereich „Vertrieb“: Kundenbetreuer darunter, Innendienst unverändert.
    $pdo->exec("INSERT INTO wenzel_contact_areas VALUES(1147,'Vertrieb',5,1)");\App\Services\OfferContactSalesArea::forget();
    $assert($byId()===['processor:11'=>['Stückgut',10],'sales:12'=>['Vertrieb',5]],'Kundenbetreuer nicht unter Vertrieb: '.json_encode($byId()));
    $assert($groups()===[12=>'Vertrieb/Kundenbetreuer',11=>'Stückgut/Innendienst'],'PDF-Gruppierung falsch: '.json_encode($groups()));

    // 3. Gleiche Person zusätzlich Innendienst: Kundenbetreuer bleibt höchste Rolle, einmal unter Vertrieb.
    $pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_offer,sort_order,show_on_pdf,created_at) VALUES(1,12,'processor',1,10,1,'2026-01-01')");
    $assert($groups()===[12=>'Vertrieb/Kundenbetreuer',11=>'Stückgut/Innendienst'],'Mehrfachrolle falsch: '.json_encode($groups()));
    $pdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=1 AND contact_id=12 AND assignment_role='processor'");

    // 4. Kundenbetreuer im PDF ausgeschaltet: keine Zeile, kein Ersatz.
    $pdo->exec("UPDATE offers SET contact_pdf_roles_json='{\"area_lead\":0,\"sales\":0}' WHERE id=1");
    $assert(array_keys($byId())===['processor:11'],'Ausgeschalteter Kundenbetreuer angedruckt');
    $pdo->exec("UPDATE offers SET contact_pdf_roles_json='{\"area_lead\":0}' WHERE id=1");

    // 5. Inaktiver Bereich „Vertrieb“: Rückfall.
    $pdo->exec('UPDATE wenzel_contact_areas SET is_active=0 WHERE id=1147');\App\Services\OfferContactSalesArea::forget();
    $assert($byId()['sales:12']===['Lagerlogistik',60],'Inaktiver Vertriebsbereich verwendet');
    $pdo->exec('UPDATE wenzel_contact_areas SET is_active=1 WHERE id=1147');\App\Services\OfferContactSalesArea::forget();

    // 6. Abfragezahl auf der produktiven Verbindungsart (AuditedPDO mit Request-Schemacache):
    // genau eine zusätzliche Abfrage je Verbindung, auch bei mehrfacher PDF-Aufbereitung.
    $audited=new \App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $count=static function() use ($audited): int {return (int)$audited->query("SHOW SESSION STATUS LIKE 'Com_stmt_execute'")->fetch()['Value'];};
    Assign::personsForPdf($audited,1,[],true);
    \App\Services\OfferContactSalesArea::forget($audited);$a=$count();Assign::personsForPdf($audited,1,[],true);$b=$count();
    $c=$count();Assign::personsForPdf($audited,1,[],true);$d=$count();
    $assert(($b-$a)-($d-$c)===1,'Zusatzabfragen: erste '.($b-$a).', wiederholt '.($d-$c));
    $assert(Assign::personsForPdf($audited,1,[],true)[0]['area_name']!==null,'AuditedPDO-Lauf leer');
    echo "PASS: personsForPdf auf MariaDB – Kundenbetreuer unter Vertrieb, Innendienst/Mehrfachrolle/Schalter unverändert, Rückfall ohne bzw. mit inaktivem Bereich, genau eine Zusatzabfrage je Verbindung (Messung: ".($b-$a)." Statements mit Ermittlung, ".($d-$c)." danach).\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
