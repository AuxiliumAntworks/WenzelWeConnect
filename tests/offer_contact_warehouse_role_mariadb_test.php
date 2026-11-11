<?php
declare(strict_types=1);
// Nutzerauftrag 10.11.2026: Ansprechpartner-Kategorie „Lagerverwaltung“ (Rolle warehouse).
// Prüft Migration 499 (wiederholbar, Bestandszeilen unverändert), Inaktivität vor der Migration,
// Auswahl/Speichern/Neuladen, PDF-Reihenfolge und -Schalter, reine Tagespreisangebote und Versionskopie.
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
$db='weconnect_contact_warehouse_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$migration=static function() use ($pdo): void {
    $sql=(string)file_get_contents(dirname(__DIR__).'/_database/migrations/499_offer_contact_warehouse_role.sql');
    $sql=preg_replace('/^--.*$/m','',$sql);
    foreach(array_filter(array_map('trim',explode(';',$sql))) as $statement)$pdo->exec($statement);
    DatabaseSchema::forget($pdo);
};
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
    $pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_offer,sort_order,show_on_pdf,created_at) VALUES(1,11,'processor',1,10,1,'2026-01-01'),(1,13,'dispatcher',1,20,0,'2026-01-01')");
    // Produktiv existieren Zeilen mit dem ENUM-Fehlerwert '' (3 Stück, 10.11.2026); sie müssen die Migration überstehen.
    $pdo->exec("SET SESSION sql_mode=''");$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,created_at) VALUES(2,11,'kaputt','2026-01-01')");
    $pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $assert((int)$pdo->query("SELECT COUNT(*) FROM offer_contact_assignments WHERE assignment_role=''")->fetchColumn()===1,'Synthetic invalid enum row missing');

    // 1. Vor Migration 499: Kategorie inaktiv, kein Formularabschnitt, keine Speicherung, Schalter wird nicht gespeichert.
    $assert(!Role::warehouseReady($pdo),'Warehouse active before migration');
    $assert(!isset(Role::config($pdo)['warehouse']),'Warehouse config before migration');
    $assert(empty(Schema::supportedAssignmentRoles($pdo)['warehouse']),'Warehouse enum before migration');
    Assign::saveAssignments($pdo,1,[['contact_id'=>11,'role'=>'processor','show_on_pdf'=>1],['contact_id'=>13,'role'=>'dispatcher','show_on_pdf'=>0],['contact_id'=>14,'role'=>'warehouse','show_on_pdf'=>1]]);
    $assert((int)$pdo->query("SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=1")->fetchColumn()===2,'Warehouse row written before migration');
    Pdf::save($pdo,1,['offer_contact_pdf_present'=>'1','offer_contact_pdf'=>['processor'=>'1','sales'=>'1','dispatcher'=>'1']]);
    $assert(!array_key_exists('warehouse',Pdf::stored($pdo,1)??[]),'Warehouse PDF switch stored before migration');
    $pdo->exec('UPDATE offers SET contact_pdf_roles_json=NULL WHERE id=1');

    // 2. Migration zweimal: identisches Ergebnis, eine Rolle, Bestandszeilen unverändert.
    $legacyRows=$pdo->query('SELECT * FROM offer_contact_assignments ORDER BY id')->fetchAll();
    $migration();$migration();
    $type=(string)$pdo->query("SHOW COLUMNS FROM offer_contact_assignments LIKE 'assignment_role'")->fetch()['Type'];
    $assert($type==="enum('processor','sales','contact','signature','dispatcher','area_lead','mailbox','warehouse')",'Unexpected enum: '.$type);
    $roles=$pdo->query("SELECT code,name,sort_order,is_active FROM wenzel_contact_roles WHERE code='warehouse'")->fetchAll();
    $assert(count($roles)===1&&$roles[0]['name']==='Lagerverwaltung'&&(int)$roles[0]['sort_order']===60&&(int)$roles[0]['is_active']===1,'Warehouse role not created exactly once');
    $assert((int)$pdo->query("SELECT is_active FROM wenzel_contact_roles WHERE code='dispo_lager'")->fetchColumn()===0,'Inactive legacy role changed');
    $assert($legacyRows===$pdo->query('SELECT * FROM offer_contact_assignments ORDER BY id')->fetchAll(),'Existing assignment rows changed by migration');
    $warehouseRoleId=(int)$pdo->query("SELECT id FROM wenzel_contact_roles WHERE code='warehouse'")->fetchColumn();
    $pdo->prepare('UPDATE wenzel_contacts SET role_id=? WHERE id IN (14,15)')->execute([$warehouseRoleId]);

    // 3. Auswahl: nur aktive Kontakte mit Rolle Lagerverwaltung, Formularabschnitt mit Mehrfachauswahl.
    $assert(Role::warehouseReady($pdo),'Warehouse inactive after migration');
    $config=Role::config($pdo);
    $assert(($config['warehouse']['label']??'')==='Lagerverwaltung'&&!empty($config['warehouse']['multiple'])&&empty($config['warehouse']['required']),'Warehouse config wrong');
    $assert(array_map('intval',array_column(Role::options($pdo,'warehouse'),'id'))===[14,15],'Warehouse options wrong');
    $assert(Role::isValid($pdo,14,'warehouse')&&!Role::isValid($pdo,13,'warehouse')&&!Role::isValid($pdo,16,'warehouse'),'Warehouse validation wrong');
    $assert(!Role::isValid($pdo,14,'dispatcher')&&!Role::isValid($pdo,14,'processor'),'Warehouse contact leaked into other roles');

    // 4. Formular-POST: Lagerverwaltung gespeichert, fremde/ungültige IDs verworfen, Disponent unverändert.
    $post=['wenzel_contacts'=>['processor'=>['11'],'dispatcher'=>['13'],'warehouse'=>['14','15','13','999']],'wenzel_contacts_pdf'=>['processor'=>'1','dispatcher'=>'1','warehouse'=>'1']];
    $assignments=Assign::fromPost($pdo,$post,1);
    $assert(array_values(array_map(static fn($r)=>(int)$r['contact_id'],array_filter($assignments,static fn($r)=>$r['role']==='warehouse')))===[14,15],'Posted warehouse ids not filtered');
    Assign::saveAssignments($pdo,1,$assignments);
    $state=Assign::state($pdo,1,[],null);
    $assert($state['contacts']['warehouse']===[14,15]&&$state['contacts']['dispatcher']===[13]&&$state['contacts']['processor']===[11],'Saved state not reloaded');
    // Erneutes Speichern ohne Lagerverwaltung entfernt sie, ohne andere Rollen zu verdoppeln.
    Assign::saveAssignments($pdo,1,Assign::fromPost($pdo,['wenzel_contacts'=>['processor'=>['11'],'dispatcher'=>['13'],'warehouse'=>['15']],'wenzel_contacts_pdf'=>['processor'=>'1','dispatcher'=>'1','warehouse'=>'1']],1));
    $assert((int)$pdo->query("SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=1 AND assignment_role='warehouse'")->fetchColumn()===1,'Warehouse resave left stale rows');
    $assert((int)$pdo->query("SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=1")->fetchColumn()===3,'Resave changed other roles');
    Assign::saveAssignments($pdo,1,Assign::fromPost($pdo,['wenzel_contacts'=>['processor'=>['11'],'dispatcher'=>['13'],'warehouse'=>['14','15']],'wenzel_contacts_pdf'=>['processor'=>'1','dispatcher'=>'1','warehouse'=>'1']],1));

    // 5. PDF: Reihenfolge Bereichsleitung → Kundenbetreuer → Innendienst → Disposition → Lagerverwaltung, Mehrfachrolle nur unter höherer Funktion.
    $rows=[['id'=>13,'name'=>'Dora Dispo','assignment_role'=>'dispatcher','department_name'=>'Lager Wien','department_sort'=>10],
        ['id'=>14,'name'=>'Lara Lager','assignment_role'=>'warehouse','department_name'=>'Lager Wien','department_sort'=>10],
        ['id'=>13,'name'=>'Dora Dispo','assignment_role'=>'warehouse','department_name'=>'Lager Wien','department_sort'=>10],
        ['id'=>11,'name'=>'Ina Innen','assignment_role'=>'processor','department_name'=>'Lager Wien','department_sort'=>10],
        ['id'=>12,'name'=>'Kurt Betreuer','assignment_role'=>'sales','department_name'=>'Lager Wien','department_sort'=>10],
        ['id'=>20,'name'=>'Bea Leitung','assignment_role'=>'area_lead','department_name'=>'Lager Wien','department_sort'=>10]];
    $groups=Data::groupPersons($rows);$titles=[];$members=[];
    foreach($groups as $group)foreach($group['roles'] as $roleKey=>$roleGroup){$titles[]=$roleGroup['title'];$members[$roleGroup['title']]=array_column($roleGroup['rows'],'id');}
    ksort($groups);
    $sortedTitles=[];foreach(reset($groups)['roles'] as $key=>$roleGroup)$sortedTitles[$key]=$roleGroup['title'];ksort($sortedTitles,SORT_NATURAL);
    $assert(array_values($sortedTitles)===['Bereichsleitung','Kundenbetreuer','Innendienst','Disposition','Lagerverwaltung'],'PDF role order wrong: '.implode(',',$sortedTitles));
    $assert($members['Lagerverwaltung']===[14]&&$members['Disposition']===[13],'Multi-role person not deduplicated to higher function');
    $assert(array_values(array_map(static fn($g)=>$g['title'],Data::groupPersons([['id'=>30,'name'=>'Historisch','contact_role_name'=>'Lagerverwaltung']])[array_key_first(Data::groupPersons([['id'=>30,'name'=>'Historisch','contact_role_name'=>'Lagerverwaltung']]))]['roles']))===['Lagerverwaltung'],'Label fallback missing');

    // 6. Echte PDF-Kontaktzeilen: Lagerverwaltung sichtbar, Schalter „Lagerverwaltung“ aus → ausgeblendet, Disponenten wie bisher über ihre Zuordnungsabteilung.
    $roleIds=static function(array $rows,string $role):array{$ids=array_map(static fn($r)=>(int)$r['id'],array_filter($rows,static fn($r)=>($r['assignment_role']??'')===$role));sort($ids);return $ids;};
    $persons=Assign::personsForPdf($pdo,1,[],true);
    $assert($roleIds($persons,'warehouse')===[14,15]&&$roleIds($persons,'processor')===[11],'Warehouse missing in PDF rows');
    $assert($roleIds($persons,'dispatcher')===[13],'Dispatcher PDF visibility changed');
    Pdf::save($pdo,1,['offer_contact_pdf_present'=>'1','offer_contact_pdf'=>['processor'=>'1','sales'=>'1','dispatcher'=>'1']]);
    $assert((Pdf::stored($pdo,1)['warehouse']??null)===0,'Unchecked warehouse switch not stored');
    $persons=Assign::personsForPdf($pdo,1,[],true);
    $assert($roleIds($persons,'warehouse')===[]&&$roleIds($persons,'processor')===[11]&&$roleIds($persons,'dispatcher')===[13],'Warehouse PDF switch not applied');
    Pdf::save($pdo,1,['offer_contact_pdf_present'=>'1','offer_contact_pdf'=>['processor'=>'1','sales'=>'1','dispatcher'=>'1','warehouse'=>'1']]);
    $assert($roleIds(Assign::personsForPdf($pdo,1,[],true),'warehouse')===[14,15],'Warehouse switch not restored');
    $assert(Pdf::forForm($pdo,0)===['area_lead'=>0],'New offer PDF defaults changed');

    // 7. Reines Tagespreisangebot: Lagerverwaltung entfällt wie Disposition; Innendienst-Vorbelegung erhält Lagerverwaltung.
    Assign::saveAssignments($pdo,3,[['contact_id'=>14,'role'=>'warehouse','show_on_pdf'=>1],['contact_id'=>12,'role'=>'sales','show_on_pdf'=>1]],true);
    $assert(Role::isPureDailyPriceOffer($pdo,3),'Synthetic daily offer not detected');
    $daily=Assign::personsForPdf($pdo,3,[],true);
    $assert($roleIds($daily,'warehouse')===[]&&$roleIds($daily,'sales')===[12],'Daily price offer PDF rule wrong');

    // 8. Version: ausdrückliche Auswahl von Disposition und Lagerverwaltung wird übernommen, Quelle unverändert.
    $source=$pdo->query("SELECT contact_id,assignment_role,show_on_pdf,sort_order FROM offer_contact_assignments WHERE offer_id=1 AND assignment_role IN ('dispatcher','warehouse') ORDER BY sort_order")->fetchAll();
    $pdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=2');
    $pdo->beginTransaction();\App\Services\OfferDispatcherCloneService::copy($pdo,1,2);$pdo->commit();
    $target=$pdo->query("SELECT contact_id,assignment_role,show_on_pdf,sort_order FROM offer_contact_assignments WHERE offer_id=2 ORDER BY sort_order")->fetchAll();
    $assert($source===$target&&count($target)===3,'Version copy of warehouse selection wrong');

    // 9. PDF-Schalter im Formular nur nach Migration und mit gemeinsamer Bezeichnung.
    $render=static function(bool $warehouse): string {
        if(!function_exists('e')){function e(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}}
        return (new \App\Views\ViewRenderer())->render('offers/contact/pdf-controls',['contactPdfRoles'=>[],'contactPdfWarehouse'=>$warehouse,'contactFunctionPdf'=>\App\Services\OfferContactFunctionPdfService::DEFAULTS]);
    };
    $with=$render(true);$without=$render(false);
    $assert(str_contains($with,'name="offer_contact_pdf[warehouse]" value="1" checked')&&str_contains($with,'<strong>Lagerverwaltung</strong>'),'Warehouse PDF switch not rendered');
    $assert(!str_contains($without,'offer_contact_pdf[warehouse]'),'Warehouse PDF switch rendered before migration');
    $assert(substr_count($without,'name="offer_contact_pdf[')===4,'Existing PDF switches changed');
    // 10. Fall Angebot 658 (10.11.2026): Gruppierung nach Bereich der Hauptabteilung wie im Editor,
    // nicht nach veraltetem eigenem Bereich; Kontakt ohne Bereich in dieselbe Gruppe; Disponenten wie bisher über ihre Zuordnungsabteilung.
    $pdo->exec('CREATE TABLE wenzel_contact_areas(id INT UNSIGNED PRIMARY KEY,name VARCHAR(150) NOT NULL,sort_order INT NOT NULL DEFAULT 100,is_active TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO wenzel_contact_areas VALUES(1,'Stückgut',10,1),(717,'Lagerlogistik',60,1)");
    $pdo->exec('CREATE TABLE wenzel_department_area_assignment(department_id INT UNSIGNED PRIMARY KEY,area_id INT UNSIGNED NOT NULL) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO wenzel_department_area_assignment VALUES(5,717)');
    $pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN area_id INT UNSIGNED NULL');DatabaseSchema::forget($pdo);
    $pdo->exec('UPDATE wenzel_contacts SET area_id=1 WHERE id IN (14,13)');
    $pdo->exec('UPDATE wenzel_contacts SET area_id=717 WHERE id=12');
    Assign::saveAssignments($pdo,1,[['contact_id'=>11,'role'=>'processor','show_on_pdf'=>1],['contact_id'=>12,'role'=>'sales','show_on_pdf'=>1],['contact_id'=>13,'role'=>'dispatcher','show_on_pdf'=>1],['contact_id'=>14,'role'=>'warehouse','show_on_pdf'=>1],['contact_id'=>15,'role'=>'warehouse','show_on_pdf'=>1]],true);
    $byRole=[];foreach(Assign::personsForPdf($pdo,1,[],true) as $row)$byRole[$row['assignment_role']][(int)$row['id']]=$row;
    $assert(($byRole['warehouse'][14]['area_name']??'')==='Lagerlogistik'&&(int)$byRole['warehouse'][14]['area_sort']===60,'Stale own area used for warehouse');
    $assert(($byRole['warehouse'][15]['area_name']??'')==='Lagerlogistik','Warehouse without own area not grouped by department area');
    // Bestehendes Verhalten: Disponenten über die Abteilung ihrer Zuordnung (hier Hauptabteilung 5 → Lagerlogistik), unverändert.
    $assert(($byRole['dispatcher'][13]['area_name']??'')==='Lagerlogistik'&&(int)($byRole['dispatcher'][13]['department_id']??0)===5,'Dispatcher grouping changed');
    $grouped=[];foreach(Data::groupPersons(array_merge(...array_map('array_values',array_values($byRole)))) as $group)$grouped[]=[$group['title'],array_map(static fn($r)=>[$r['title'],array_column($r['rows'],'name')],array_values($group['roles']))];
    $lager=array_values(array_filter($grouped,static fn($g)=>$g[0]==='Lagerlogistik'));
    $assert(count($lager)===1,'Lagerlogistik heading not unique');
    $assert($lager[0][1]===[['Kundenbetreuer',['Kurt Betreuer']],['Innendienst',['Ina Innen']],['Disposition',['Dora Dispo']],['Lagerverwaltung',['Lara Lager','Leo Lager']]],'Lagerlogistik group content wrong: '.json_encode($lager));
    $pdo->exec('UPDATE wenzel_contacts SET department_id=999 WHERE id=15');
    $byRole=[];foreach(Assign::personsForPdf($pdo,1,[],true) as $row)$byRole[$row['assignment_role']][(int)$row['id']]=$row;
    $assert(($byRole['warehouse'][15]['area_name']??null)===null&&($byRole['warehouse'][15]['department_name']??'')==='Allgemein','Missing department must keep existing fallback');
    echo "PASS: migration 499 repeatable with unchanged rows (incl. invalid enum rows), inert before migration, options/validation, save/reload/resave, PDF order/dedup/switch, daily price rule, version copy, form switch, grouping by department area (offer 658 case).\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
