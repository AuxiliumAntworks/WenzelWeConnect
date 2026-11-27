<?php
declare(strict_types=1);
/* Migration 542 (Stornogebühren Intermodal in WeCombi-Angeboten aus dem Baustein neu laden) auf der
   isolierten lokalen MariaDB: Produktivstruktur, synthetische Daten, zwei Läufe. Eigene Zufallsdatenbank,
   nur Socket, keine .env. Optional WC_TEST_MARIADB_RUNTIME für eine weitere isolierte Instanz mit Marker. */
require __DIR__.'/../app/bootstrap.php';
function wsrCheck(bool $ok,string $message): void { if(!$ok) throw new RuntimeException($message); echo "ok: $message\n"; }
$uid=posix_geteuid();
$runtime=getenv('WC_TEST_MARIADB_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
wsrCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid,'Local runtime ownership');
wsrCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
wsrCheck(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF','Isolierte Instanz ohne TCP');
$database='weconnect_storno_reload_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$database.'`');
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/support/wecombi_storno_reload_ddl.sql')) as $sql) { if (trim($sql) !== '') { $pdo->exec($sql); } }

    $newContent='{"time":1,"blocks":[{"id":"a","type":"paragraph","data":{"text":"<b>Fixplätze</b>"}},{"id":"b","type":"paragraph","data":{"text":"Stornierung am Vortag bis 12:00 Uhr | es entstehen keine Kosten"}}],"version":"2.31.6"}';
    $oldPartial='{"time":2,"blocks":[{"id":"c","type":"paragraph","data":{"text":"Stornierung am Vortag | es entstehen keine Kosten"}}],"version":"2.31.6"}';
    $pdo->exec("INSERT INTO app_tenants (id,code,name,access_enabled) VALUES (1,'wenzel','Wenzel Logistics GmbH',1),(3,'wecombi','WeCombi',1)");
    $blockIns=$pdo->prepare("INSERT INTO offer_blocks (id,category_id,code,name,block_type,default_title,default_content,default_data_json,config_json,created_at,updated_at) VALUES (?,1,?,?,'content',?,?,'{}','{\"editor\":\"free_text\"}',NOW(),NOW())");
    $blockIns->execute([66,'intermodal.cancellation_fees','Stornogebühren Intermodal','Stornogebühren Intermodal',$newContent]);
    $blockIns->execute([70,'intermodal.other','Anderer Baustein','Anderer Baustein','{"blocks":[]}']);
    $offerIns=$pdo->prepare("INSERT INTO offers (id,tenant_id,offer_number,customer_id,title,status,hidden_at,created_at,updated_at) VALUES (?,?,?,1,'T',?,?,NOW(),NOW())");
    $offerIns->execute([917,3,'WEC26-00001','draft',null]);
    $offerIns->execute([933,3,'WEC26-00006','approved',null]);
    $offerIns->execute([1004,3,'WEC26-00021','draft','2026-11-25 10:23:33']);
    $offerIns->execute([500,1,'WEN26-00001','draft',null]);
    $data='{"editor":"free_text","loaded_from_block":true,"text_align":"left","page_break_mode":"none","keep_together":false,"post_content":"{\\"blocks\\":[]}"}';
    $instIns=$pdo->prepare("INSERT INTO offer_block_instances (id,offer_id,block_id,block_code,title,content,data_json,is_enabled,edit_status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,'2026-11-01 00:00:00','2026-11-01 00:00:00')");
    $instIns->execute([1,917,66,'intermodal.cancellation_fees','Stornogebühren Intermodal',$oldPartial,$data,1,'complete']); // Teilinhalt
    $instIns->execute([2,933,66,'intermodal.cancellation_fees','Eigener Titel',$oldPartial,$data,1,'open']);            // freigegeben
    $instIns->execute([3,933,66,'intermodal.cancellation_fees','Stornogebühren Intermodal',$oldPartial,null,0,'open']);  // ausgeschaltet, ohne data_json
    $instIns->execute([4,1004,66,'intermodal.cancellation_fees','Stornogebühren Intermodal',$oldPartial,$data,1,'open']); // Papierkorb
    $instIns->execute([5,917,70,'intermodal.other','Anderer Baustein',$oldPartial,$data,1,'open']);                     // anderer Baustein
    $instIns->execute([6,500,66,'intermodal.cancellation_fees','Stornogebühren Intermodal',$oldPartial,$data,1,'open']);  // anderer Mandant

    $migration=(string)file_get_contents(__DIR__.'/../_database/migrations/542_wecombi_intermodal_cancellation_reload.sql');
    $run=static function() use ($pdo,$migration): void { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { if (trim($sql) !== '') { $pdo->exec($sql); } } };
    $run();
    $rows=[]; foreach ($pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll() as $r) { $rows[(int)$r['id']]=$r; }
    foreach ([1,2,3,4] as $id) {
        wsrCheck($rows[$id]['content']===$newContent,"Instanz $id: Inhalt = Vorbelegung");
        wsrCheck($rows[$id]['title']==='Stornogebühren Intermodal',"Instanz $id: Titel = Vorbelegung");
        $d=json_decode((string)$rows[$id]['data_json'],true);
        wsrCheck(is_array($d) && $d['loaded_from_block']===true && $d['editor']==='free_text' && $d['template_reloaded_source']==='migration_542' && $d['template_reloaded_by']===null && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d$/',(string)$d['template_reloaded_at'])===1,"Instanz $id: Reload-Kennzeichen gesetzt");
        wsrCheck($rows[$id]['updated_at']!=='2026-11-01 00:00:00',"Instanz $id: updated_at aktualisiert");
    }
    $d1=json_decode((string)$rows[1]['data_json'],true);
    wsrCheck($d1['text_align']==='left' && $d1['page_break_mode']==='none' && $d1['keep_together']===false && $d1['post_content']==='{"blocks":[]}','Übrige data_json-Werte bleiben erhalten');
    wsrCheck((int)$rows[3]['is_enabled']===0 && $rows[2]['edit_status']==='open' && $rows[1]['edit_status']==='complete','Aktiv-/Bearbeitungsstatus unverändert');
    foreach ([5=>'Anderer Baustein',6=>'anderer Mandant'] as $id=>$why) {
        wsrCheck($rows[$id]['content']===$oldPartial && $rows[$id]['data_json']===$data && $rows[$id]['updated_at']==='2026-11-01 00:00:00',"Instanz $id ($why) unverändert");
    }
    $offers=$pdo->query('SELECT id,status,hidden_at,updated_at FROM offers ORDER BY id')->fetchAll();
    wsrCheck(array_column($offers,'status')===['draft','draft','approved','draft'] && $offers[3]['hidden_at']==='2026-11-25 10:23:33','Angebotsstatus und Papierkorb unverändert');

    $before=$pdo->query('SELECT id,title,content,data_json,updated_at FROM offer_block_instances ORDER BY id')->fetchAll();
    $pdo->exec("UPDATE offer_block_instances SET updated_at='2026-11-02 00:00:00' WHERE id IN (1,2,3,4)");
    $run();
    $after=$pdo->query('SELECT id,title,content,data_json,updated_at FROM offer_block_instances ORDER BY id')->fetchAll();
    wsrCheck(array_column($after,'updated_at','id')[1]==='2026-11-02 00:00:00' && array_column($after,'data_json','id')===array_column($before,'data_json','id'),'Zweiter Lauf ändert nichts');
    echo "OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
