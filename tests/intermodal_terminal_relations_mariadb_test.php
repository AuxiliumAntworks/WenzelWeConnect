<?php
declare(strict_types=1);
/* Migration 540 (Relationskatalog Terminal → Terminal, Nutzerauftrag 25.11.2026) und
   IntermodalTerminalRelationCatalog auf der isolierten lokalen MariaDB: zwei Migrationsläufe,
   Pflicht-/Duplikat-/Gegenrichtungsregeln, Transaktion, Fremdschlüssel beim Terminal-Löschen.
   Eigene Zufallsdatenbank, nur Socket, keine .env. */
require __DIR__.'/../app/bootstrap.php';
use App\Services\IntermodalTerminalRelationCatalog as Catalog;
use App\Services\RelationValidationException;
function relCheck(bool $ok,string $message): void { if(!$ok) throw new RuntimeException($message); }
function relErrors(PDO $pdo,array $input): array { try { Catalog::save($pdo,Catalog::form($input),7); return []; } catch (RelationValidationException $e) { return $e->errors(); } }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
relCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid,'Local runtime ownership');
relCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
relCheck(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF','Wrong database instance');
$database='weconnect_relations_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$database.'`');
    relCheck(!Catalog::ready($pdo) && Catalog::rows($pdo)===[] && Catalog::terminalUsage($pdo,1)===0,'Ohne Migration: Katalog nicht bereit, keine Fehler');
    // Struktur wie Produktion (SHOW CREATE TABLE offer_intermodal_terminals, 25.11.2026).
    $pdo->exec("CREATE TABLE offer_intermodal_terminals (id int(10) unsigned NOT NULL AUTO_INCREMENT, code varchar(80) DEFAULT NULL, name varchar(190) NOT NULL,
        direction varchar(40) NOT NULL DEFAULT 'both', street varchar(190) DEFAULT NULL, zip varchar(30) DEFAULT NULL, city varchar(120) DEFAULT NULL,
        country_code varchar(5) DEFAULT NULL, latitude decimal(10,7) DEFAULT NULL, longitude decimal(10,7) DEFAULT NULL, notes text DEFAULT NULL,
        sort_order int(11) NOT NULL DEFAULT 100, is_active tinyint(1) NOT NULL DEFAULT 1, created_at datetime DEFAULT NULL, updated_at datetime DEFAULT NULL,
        PRIMARY KEY (id), UNIQUE KEY code (code), KEY idx_intermodal_terminals_direction (direction), KEY idx_intermodal_terminals_active (is_active,sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO offer_intermodal_terminals (id,code,name,country_code,is_active) VALUES
        (27,'srb_batajnica','Terminal Batajnica (Serbien)','RS',1),(3,'deu_duisburg','Terminal Duisburg (Deutschland)','DE',1),
        (10,'aut_wels','Terminal Wels (Österreich)','AT',1),(12,'pol_zdunska_wola','Terminal Zduńska Wola (Polen)','PL',0)");
    $before=$pdo->query('SELECT * FROM offer_intermodal_terminals ORDER BY id')->fetchAll();
    foreach ([1,2] as $_) {
        foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/540_intermodal_terminal_relations.sql')) as $sql) { $pdo->exec($sql); }
    }
    relCheck($pdo->query('SELECT * FROM offer_intermodal_terminals ORDER BY id')->fetchAll()===$before,'Bestandsdaten der Umschlagplätze unverändert');
    // Migration 541 (Abfahrten mehrzeilig): Bestandstext bleibt, Spalte TEXT, zweimal ausführbar.
    $pdo->exec("INSERT INTO offer_intermodal_terminal_relations (from_terminal_id,to_terminal_id,departures,created_at,updated_at) VALUES (10,12,'Woche A: 1 x wöchentlich, Woche B: 2x wöchentlich',NOW(),NOW())");
    foreach ([1,2] as $_) {
        foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/541_intermodal_relation_departures_text.sql')) as $sql) { $pdo->exec($sql); }
    }
    $column=$pdo->query("SELECT DATA_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_intermodal_terminal_relations' AND COLUMN_NAME='departures'")->fetch();
    relCheck($column['DATA_TYPE']==='text' && $column['IS_NULLABLE']==='NO','Spalte departures ist TEXT NOT NULL: '.json_encode($column));
    relCheck($pdo->query('SELECT departures FROM offer_intermodal_terminal_relations WHERE from_terminal_id=10 AND to_terminal_id=12')->fetchColumn()==='Woche A: 1 x wöchentlich, Woche B: 2x wöchentlich','Bestandstext unverändert');
    $pdo->exec('DELETE FROM offer_intermodal_terminal_relations');
    relCheck(Catalog::ready($pdo) && Catalog::rows($pdo)===[],'Nach zwei Läufen: leere Tabelle');
    $fks=$pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='offer_intermodal_terminal_relations'")->fetchColumn();
    relCheck((int)$fks===2,'Zwei Fremdschlüssel auf Umschlagplätze');

    // Pflichtangaben und Start ≠ Ziel.
    $errors=relErrors($pdo,['vice_versa'=>'1']);
    relCheck(isset($errors['from_terminal_id'],$errors['to_terminal_id']),'Start und Ziel sind Pflicht');
    relCheck(isset(relErrors($pdo,['from_terminal_id'=>27,'to_terminal_id'=>27])['to_terminal_id']),'Start = Ziel abgelehnt');
    relCheck(isset(relErrors($pdo,['from_terminal_id'=>27,'to_terminal_id'=>999])['to_terminal_id']),'Unbekannter Umschlagplatz abgelehnt');
    relCheck(isset(relErrors($pdo,['from_terminal_id'=>27,'to_terminal_id'=>3,'departures'=>str_repeat('x',60001)])['departures']),'Abfahrten begrenzt (Editor.js, Migration 541)');
    relCheck(Catalog::rows($pdo)===[],'Fehlerfälle speichern nichts');

    // Anlegen Batajnica ↔ Duisburg.
    $notes='{"time":1,"blocks":[{"type":"paragraph","data":{"text":"Abholung {customer.name}"}}],"version":"2.31.6"}';
    $longDepartures='{"time":1764000000000,"blocks":[{"id":"abc","type":"paragraph","data":{"text":"Woche A: 1 x wöchentlich<br>Woche B: 2 x wöchentlich, Abfahrt jeweils Montag und Donnerstag ab 18:00 Uhr"}}],"version":"2.31.6"}';
    $saved=Catalog::save($pdo,Catalog::form(['from_terminal_id'=>27,'to_terminal_id'=>3,'vice_versa'=>'1','departures'=>$longDepartures,'transit_time'=>'48 h','notes'=>$notes,'sort_order'=>'10','is_active'=>'1']),7);
    relCheck($saved['created'] && $saved['id']>0,'Relation angelegt');
    $row=Catalog::find($pdo,$saved['id']);
    relCheck(strlen($longDepartures)>190 && Catalog::departuresText($row['departures'])==="Woche A: 1 x wöchentlich\nWoche B: 2 x wöchentlich, Abfahrt jeweils Montag und Donnerstag ab 18:00 Uhr",'Lange Editor.js-Abfahrten gespeichert, mehrzeilig lesbar');
    relCheck((int)$row['vice_versa']===1 && $row['transit_time']==='48 h' && $row['notes']===$notes && (int)$row['created_by']===7,'Werte gespeichert, Variable bleibt als Platzhalter');
    $list=Catalog::rows($pdo);
    relCheck(count($list)===1 && $list[0]['from_name']==='Terminal Batajnica (Serbien)' && $list[0]['to_name']==='Terminal Duisburg (Deutschland)','Liste mit Terminalnamen');
    relCheck(Catalog::label('A','B',true)==='A ↔ B' && Catalog::label('A','B',false)==='A → B','Anzeige ↔/→');

    // Duplikate: gleiche Richtung, Gegenrichtung bei vice versa.
    relCheck(relErrors($pdo,['from_terminal_id'=>27,'to_terminal_id'=>3])===['to_terminal_id'=>'Diese Relation ist bereits angelegt.'],'Gleiches Paar abgelehnt');
    relCheck(relErrors($pdo,['from_terminal_id'=>3,'to_terminal_id'=>27])===['to_terminal_id'=>'Die Gegenrichtung ist bereits mit „vice versa“ angelegt.'],'Gegenrichtung bei vice versa abgelehnt');
    // Einseitige Relation Wels → Duisburg: Gegenrichtung ohne vice versa erlaubt, mit vice versa nicht.
    $wels=Catalog::save($pdo,Catalog::form(['from_terminal_id'=>10,'to_terminal_id'=>3,'is_active'=>'1']),7);
    relCheck(isset(relErrors($pdo,['from_terminal_id'=>3,'to_terminal_id'=>10,'vice_versa'=>'1'])['to_terminal_id']),'Neue Gegenrichtung mit vice versa abgelehnt');
    $back=Catalog::save($pdo,Catalog::form(['from_terminal_id'=>3,'to_terminal_id'=>10,'is_active'=>'1']),7);
    relCheck($back['created'],'Gegenrichtung als eigene Relation erlaubt');
    relCheck(isset(relErrors($pdo,['id'=>$wels['id'],'from_terminal_id'=>10,'to_terminal_id'=>3,'vice_versa'=>'1'])['to_terminal_id']),'Nachträgliches vice versa bei vorhandener Gegenrichtung abgelehnt');

    // Bearbeiten: eigene Zeile zählt nicht als Duplikat; leerer Hinweis → NULL; inaktives Terminal bleibt wählbar.
    $updated=Catalog::save($pdo,Catalog::form(['id'=>$saved['id'],'from_terminal_id'=>27,'to_terminal_id'=>3,'vice_versa'=>'1','departures'=>'{"blocks":[]}','notes'=>'{"blocks":[]}','sort_order'=>'5']),9);
    $row=Catalog::find($pdo,$saved['id']);
    relCheck($row['departures']==='','Leerer Editor.js-Inhalt als leerer Text gespeichert');
    relCheck(!$updated['created'] && $updated['id']===$saved['id'] && $row['notes']===null && (int)$row['is_active']===0 && (int)$row['updated_by']===9 && (int)$row['created_by']===7,'Bearbeiten ohne Duplikatfehler, leerer Hinweis, deaktiviert');
    $inactive=Catalog::save($pdo,Catalog::form(['from_terminal_id'=>12,'to_terminal_id'=>27]),7);
    relCheck($inactive['created'],'Inaktiver Umschlagplatz zulässig (Katalogwert)');
    $order=array_map(static fn(array $r): int=>(int)$r['id'],Catalog::rows($pdo));
    relCheck(array_slice($order,0,2)===[$back['id'],$wels['id']] || array_slice($order,0,2)===[$wels['id'],$back['id']],'Aktive Relationen zuerst');
    relCheck((int)Catalog::find($pdo,$inactive['id'])['is_active']===0,'Ohne Häkchen „aktiv“ inaktiv gespeichert');
    relCheck(isset(relErrors($pdo,['id'=>999999,'from_terminal_id'=>10,'to_terminal_id'=>27])['from_terminal_id']),'Gelöschte Relation beim Bearbeiten erkannt');

    // Terminal-Löschen: Nutzung zählen, Fremdschlüssel verhindert Löschen.
    relCheck(Catalog::terminalUsage($pdo,3)===3 && Catalog::terminalUsage($pdo,27)===2 && Catalog::terminalUsage($pdo,999)===0,'Nutzung je Umschlagplatz');
    try { $pdo->exec('DELETE FROM offer_intermodal_terminals WHERE id=3'); relCheck(false,'Fremdschlüssel greift nicht'); } catch (PDOException) {}
    relCheck((int)$pdo->query('SELECT COUNT(*) FROM offer_intermodal_terminals WHERE id=3')->fetchColumn()===1,'Verwendeter Umschlagplatz bleibt');

    // Relation löschen.
    relCheck(Catalog::delete($pdo,$back['id'])===['from_terminal_id'=>3,'to_terminal_id'=>10] && Catalog::find($pdo,$back['id'])===null,'Relation gelöscht');
    relCheck(Catalog::delete($pdo,$back['id'])===null,'Doppeltes Löschen ohne Fehler');
    relCheck(!$pdo->inTransaction(),'Keine offene Transaktion');
    echo "intermodal terminal relations mariadb test passed\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
