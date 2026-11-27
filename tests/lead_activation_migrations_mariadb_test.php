<?php
declare(strict_types=1);
/* Migrationen 545 (Rechtebereich „leads“ wie Angebote), 546 (Übernahme Wenzel-Microsoft-Altquellen aus
   Partition 0) und 547 (Bereich „leads“ in den Mandantenfreigaben) auf der isolierten lokalen MariaDB mit Produktionsstrukturen (tests/support/lead_activation_ddl.sql).
   Je zwei Läufe; eindeutige Treffer, Mehrdeutigkeit, fremder Mandant, Groß-/Kleinschreibung, Benutzerbindung,
   Schlüsselkonflikt, deaktivierte Zuordnung, updated_at. Eigene Zufallsdatenbank, nur Socket, keine .env.
   Laufzeitverzeichnis optional über WECONNECT_MARIADB_RUNTIME (nur /private/tmp/weconnect-mariadb-<UID>…). */
require __DIR__.'/../app/bootstrap.php';
function laCheck(bool $ok,string $message): void { if(!$ok) throw new RuntimeException('FEHLER: '.$message); echo "ok - $message\n"; }
$uid=posix_geteuid();$runtime=(string)(getenv('WECONNECT_MARIADB_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid);
if(!str_starts_with($runtime,'/private/tmp/weconnect-mariadb-'.$uid))throw new RuntimeException('Unzulässiges Laufzeitverzeichnis');
if(is_link($runtime) || !is_dir($runtime) || fileowner($runtime)!==$uid)throw new RuntimeException('Local runtime ownership');
if(trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if(realpath($server['datadir'])!==realpath($runtime.'/data') || (int)$server['socket_only']!==1 || $server['events']!=='OFF')throw new RuntimeException('Wrong database instance');
$database='weconnect_leadact_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$split=static fn(string $file):array=>App\Database\MigrationRunner::splitStatements((string)file_get_contents($file));
$run=static function(string $name) use($pdo,$split):void{foreach($split(__DIR__.'/../_database/migrations/'.$name) as $sql)$pdo->exec($sql);};
$one=static fn(string $sql)=>$pdo->query($sql)->fetchColumn();
try {
    $pdo->exec('USE `'.$database.'`');
    foreach($split(__DIR__.'/support/lead_activation_ddl.sql') as $sql)$pdo->exec($sql);
    $pdo->exec("INSERT INTO app_tenants (id,code) VALUES (1,'wenzel'),(2,'globalmind'),(3,'wecombi')");

    // ---- 545: Rechte
    $roles=[[1,6,'admin',3],[1,9,'viewer',2],[1,10,'disponent',3],[2,11,'admin',3],[2,14,'viewer',2],[3,17,'sales_internal',3]];
    foreach(['customers','offers'] as $scope)$pdo->exec("INSERT INTO tenant_permission_scopes VALUES (1,'$scope',1),(2,'$scope',1),(3,'$scope',1)");
    foreach($roles as [$t,$id,$code,$level]){
        $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code) VALUES ($id,$t,'$code')");
        $pdo->exec("INSERT INTO tenant_role_permissions VALUES ($t,$id,'offers',$level),($t,$id,'customers',2)");
    }
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code) VALUES (30,3,'ohne_angebote')"); // Rolle ohne Angebotsstufe
    $run('545_lead_tenant_permission_scope.sql');
    laCheck((int)$one("SELECT COUNT(*) FROM tenant_permission_scopes WHERE scope_code='leads' AND is_enabled=1")===3,'Bereich leads in allen drei Mandanten eingeschaltet');
    foreach($roles as [$t,$id,$code,$level])
        laCheck((int)$one("SELECT access_level FROM tenant_role_permissions WHERE tenant_id=$t AND role_id=$id AND scope_code='leads'")===$level,"Mandant $t Rolle $code: Lead-Stufe $level wie Angebote");
    laCheck($one("SELECT COUNT(*) FROM tenant_role_permissions WHERE role_id=30")==0,'Rolle ohne Angebotsstufe erhält keine Lead-Stufe');
    // Später bewusst geänderte Werte bleiben bei erneutem Lauf erhalten.
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=1 WHERE tenant_id=1 AND role_id=9 AND scope_code='leads'");
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=3 AND scope_code='leads'");
    $run('545_lead_tenant_permission_scope.sql');
    laCheck((int)$one("SELECT access_level FROM tenant_role_permissions WHERE tenant_id=1 AND role_id=9 AND scope_code='leads'")===1,'Zweiter Lauf überschreibt gepflegte Stufe nicht');
    laCheck((int)$one("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=3 AND scope_code='leads'")===0,'Zweiter Lauf schaltet bewusst ausgeschalteten Bereich nicht wieder ein');
    laCheck((int)$one("SELECT COUNT(*) FROM tenant_role_permissions WHERE scope_code='leads'")===6,'Keine doppelten Rollenstufen');

    // ---- 546: Übernahme
    $bind=$pdo->prepare('INSERT INTO tenant_lead_microsoft_bindings (id,binding_hash,tenant_id,user_id,connection_id,provider_tenant_id,provider_user_id,source_kind,source_id,source_name,source_hash,mailbox_id,is_enabled,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1)');
    foreach([
        [5,1,1,7,'appointments','CAL-A1',null,1],[6,1,1,7,'leads','CAL-L1',null,1],
        [3,1,3,2,'appointments','CAL-A3',null,1],[4,1,3,2,'leads','CAL-L3',null,1],
        [17,1,19,20,'mailbox','box@example.test',7136,1],
        [20,2,1,7,'appointments','CAL-GM',null,1],           // Global-Mind-Zuordnung: nie Ziel der Wenzel-Übernahme
        [21,1,6,3,'appointments','CAL-DUP',null,1],[22,1,6,3,'leads','CAL-DUP',null,1], // mehrdeutig
        [23,1,8,9,'appointments','CAL-OFF',null,0],          // deaktiviert
    ] as [$id,$tenant,$user,$conn,$kind,$src,$mailbox,$enabled]) $bind->execute([$id,hash('sha256',"b$id"),$tenant,$user,$conn,'pt','pu',$kind,$src,$src,hash('sha256',$src),$mailbox,$enabled]);
    $at='2026-01-02 03:04:05';
    $pdo->exec("INSERT INTO leads (id,tenant_id,outlook_calendar_id,outlook_event_id,updated_at) VALUES
        (1,1,'CAL-A1','E1','$at'),(2,1,'CAL-L1','E2','$at'),(3,1,'cal-a1','E3','$at'),(4,2,'CAL-GM','E4','$at'),
        (5,1,'CAL-DUP','E5','$at'),(6,1,'CAL-A1','','$at'),(7,1,'CAL-OFF','E7','$at'),(8,1,'CAL-A3','E8','$at'),(9,NULL,'CAL-A1','E9','$at')");
    $pdo->exec("INSERT INTO lead_follow_up_outlook_events (id,lead_id,source_type,source_id,responsible_user_id,follow_up_at,calendar_id,outlook_event_id,created_at,updated_at) VALUES
        (11,1,'lead',1,1,'$at','CAL-L1','F1','$at','$at'),(12,1,'lead',2,1,'$at','CAL-A1','F2','$at','$at'),
        (13,4,'lead',3,1,'$at','CAL-L1','F3','$at','$at'),(14,1,'lead',4,14,'$at',NULL,NULL,'$at','$at')");
    $pdo->exec("INSERT INTO lead_outlook_inbox (id,user_id,calendar_id,outlook_event_id,subject,status,converted_lead_id,created_at,updated_at,tenant_id) VALUES
        (21,1,'CAL-A1','I1','s','pending',NULL,'$at','$at',NULL),(22,3,'CAL-A1','I2','s','pending',NULL,'$at','$at',NULL),
        (23,1,'CAL-L1','I3','s','converted',1,'$at','$at',NULL),(24,1,'CAL-A1','I4','s','converted',4,'$at','$at',NULL),
        (25,1,'CAL-A1','I5','s','pending',NULL,'$at','$at',NULL)");
    $pdo->exec("INSERT INTO lead_outlook_inbox (id,user_id,calendar_id,outlook_event_id,subject,status,created_at,updated_at,binding_id,tenant_id) VALUES (26,1,'CAL-A1','I5','s','pending','$at','$at',5,1)"); // bereits gebundenes Duplikat → Konflikt für 25
    $pdo->exec("INSERT INTO lead_calendar_sync_states (id,user_id,calendar_id,created_at,updated_at) VALUES (31,1,'CAL-A1','$at','$at'),(32,3,'CAL-A3','$at','$at'),(33,6,'CAL-X','$at','$at')");
    $pdo->exec("INSERT INTO lead_calendar_subscriptions (id,user_id,calendar_id,client_state,status,created_at,updated_at) VALUES (41,1,'CAL-L1','c','error','$at','$at'),(42,3,'CAL-A3','c','error','$at','$at')");
    $pdo->exec("INSERT INTO lead_email_imports (id,lead_id,source_connection_id,source_mailbox_id,graph_message_id,imported_at) VALUES (51,1,20,7136,'G1','$at'),(52,1,99,1,'G2','$at'),(53,4,20,7136,'G3','$at')");

    $run('546_lead_microsoft_legacy_adoption.sql');
    $lead=static fn(int $id)=>(int)$one("SELECT outlook_binding_id FROM leads WHERE id=$id");
    laCheck($lead(1)===5,'Lead mit Terminkalender → Wenzel-Zuordnung appointments');
    laCheck($lead(2)===6,'Lead im Lead-Kalender → Wenzel-Zuordnung leads');
    laCheck($lead(3)===0,'Abweichende Groß-/Kleinschreibung der Kalender-ID wird nicht zugeordnet');
    laCheck($lead(4)===0,'Global-Mind-Lead wird nicht übernommen');
    laCheck($lead(5)===0,'Mehrdeutige Kalender-ID bleibt in Partition 0');
    laCheck($lead(6)===0,'Lead ohne Outlook-Termin bleibt unverändert');
    laCheck($lead(7)===0,'Deaktivierte Zuordnung wird nicht verwendet');
    laCheck($lead(8)===3,'Lead eines anderen Benutzers erhält dessen Zuordnung');
    laCheck($lead(9)===0,'Lead ohne Mandant wird nicht übernommen');
    laCheck($one("SELECT COUNT(*) FROM leads WHERE updated_at<>'$at'")==0,'updated_at aller Leads unverändert');
    $fu=static fn(int $id)=>(int)$one("SELECT binding_id FROM lead_follow_up_outlook_events WHERE id=$id");
    laCheck($fu(11)===6 && $fu(12)===0 && $fu(13)===0 && $fu(14)===0,'Wiedervorlagen: nur Lead-Kalender, nur Wenzel-Lead, nur mit Termin-ID');
    $in=static fn(int $id)=>$pdo->query("SELECT binding_id,tenant_id FROM lead_outlook_inbox WHERE id=$id")->fetch();
    laCheck($in(21)==['binding_id'=>5,'tenant_id'=>1],'Inbox: Terminkalender desselben Benutzers + Mandant Wenzel');
    laCheck((int)$in(22)['binding_id']===0,'Inbox eines anderen Benutzers mit fremder Kalender-ID bleibt');
    laCheck((int)$in(23)['binding_id']===0,'Inbox im Lead-Kalender (keine Terminquelle) bleibt');
    laCheck((int)$in(24)['binding_id']===0,'Inbox mit umgewandeltem Global-Mind-Lead bleibt');
    laCheck((int)$in(25)['binding_id']===0 && $in(25)['tenant_id']===null,'Inbox mit Schlüsselkonflikt bleibt unverändert');
    $st=static fn(string $t,int $id)=>(int)$one("SELECT binding_id FROM $t WHERE id=$id");
    laCheck($st('lead_calendar_sync_states',31)===5 && $st('lead_calendar_sync_states',32)===3 && $st('lead_calendar_sync_states',33)===0,'Sync-Zustände je Benutzer zugeordnet, unbekannter Kalender bleibt');
    laCheck($st('lead_calendar_subscriptions',41)===0 && $st('lead_calendar_subscriptions',42)===3,'Subscriptions nur für Terminkalender');
    $em=static fn(int $id)=>(int)$one("SELECT source_binding_id FROM lead_email_imports WHERE id=$id");
    laCheck($em(51)===17 && $em(52)===0 && $em(53)===0,'Mailimport über Verbindung+Postfach, nur Wenzel-Lead');
    $snapshot=static fn()=>json_encode([$pdo->query('SELECT * FROM leads ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM lead_follow_up_outlook_events ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM lead_outlook_inbox ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM lead_calendar_sync_states ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM lead_calendar_subscriptions ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM lead_email_imports ORDER BY id')->fetchAll()]);
    $before=$snapshot();$run('546_lead_microsoft_legacy_adoption.sql');
    laCheck($snapshot()===$before,'Zweiter Lauf von 546 ändert nichts');
    // ---- 547: Bereich 'leads' in den Freigabetabellen (Produktionsstruktur, Bedingungen Stand Migration 524)
    $pdo->exec("CREATE TABLE tenant_area_releases (tenant_id int(10) unsigned NOT NULL, area varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, is_released tinyint(3) unsigned NOT NULL DEFAULT 0, revision int(10) unsigned NOT NULL DEFAULT 0, updated_by int(10) unsigned DEFAULT NULL, updated_at datetime(6) DEFAULT NULL, PRIMARY KEY (tenant_id,area), CONSTRAINT fk_tenant_area_release_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id), CONSTRAINT chk_tenant_area_release_flag CHECK (is_released in (0,1)), CONSTRAINT chk_tenant_area_release_area CHECK (area in ('customers','offers','tenders','revenue'))) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE tenant_area_release_audit (id bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant_id int(10) unsigned NOT NULL, area varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, actor_id int(10) unsigned DEFAULT NULL, action varchar(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, reason varchar(255) NOT NULL, before_json longtext DEFAULT NULL, after_json longtext NOT NULL, occurred_at datetime(6) NOT NULL DEFAULT current_timestamp(6), CONSTRAINT fk_tenant_area_audit_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id), CONSTRAINT chk_tenant_area_audit_actor CHECK (actor_id is not null or action = 'migration'), CONSTRAINT chk_tenant_area_audit_action CHECK (action in ('release','block','migration','setup','adopt','start')), CONSTRAINT chk_tenant_area_audit_area CHECK (area in ('workspace','customers','offers','tenders','revenue','setup','startvalues'))) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO tenant_area_releases (tenant_id,area,is_released) VALUES (2,'offers',1),(2,'revenue',0)");
    $pdo->exec("INSERT INTO tenant_area_release_audit (tenant_id,area,actor_id,action,reason,after_json) VALUES (2,'offers',1,'release','Bestand','{}')");
    $refusedSql=static function(string $sql) use($pdo):bool{try{$pdo->exec($sql);return false;}catch(PDOException){return true;}};
    laCheck($refusedSql("INSERT INTO tenant_area_releases (tenant_id,area,is_released) VALUES (2,'leads',1)"),'Vor 547 ist leads nicht zulässig');
    $run('547_lead_tenant_area.sql');$run('547_lead_tenant_area.sql');
    $pdo->exec("INSERT INTO tenant_area_releases (tenant_id,area,is_released,revision,updated_by) VALUES (2,'leads',1,1,1)");
    $pdo->exec("INSERT INTO tenant_area_release_audit (tenant_id,area,actor_id,action,reason,after_json) VALUES (2,'leads',1,'release','Testfreigabe','{}')");
    laCheck((int)$one("SELECT COUNT(*) FROM tenant_area_releases")===3 && (int)$one("SELECT COUNT(*) FROM tenant_area_release_audit")===2,'547 zweimal: Bestandszeilen erhalten, leads zulässig');
    laCheck($refusedSql("INSERT INTO tenant_area_releases (tenant_id,area,is_released) VALUES (3,'unbekannt',1)") && $refusedSql("INSERT INTO tenant_area_release_audit (tenant_id,area,actor_id,action,reason,after_json) VALUES (2,'unbekannt',1,'release','x','{}')"),'Unbekannte Bereiche weiterhin abgewiesen');
    echo "lead_activation_migrations_mariadb_test: bestanden\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
