<?php
declare(strict_types=1);
/* Migration 544 (drei unzugeordnete Outlook-Add-in-Leads → Wenzel) auf der isolierten lokalen MariaDB:
   Produktivspaltentypen, zwei Läufe, nur die drei IDs mit tenant_id NULL, updated_at unverändert, fehlender
   bzw. mehrdeutiger Mandant „wenzel“ ändert nichts. Eigene Zufallsdatenbank, nur Socket, keine .env.
   Laufzeitverzeichnis optional über WECONNECT_MARIADB_RUNTIME (nur /private/tmp/weconnect-mariadb-<UID>…). */
require __DIR__.'/../app/bootstrap.php';
function leadAddinCheck(bool $ok,string $message): void { if(!$ok) throw new RuntimeException($message); echo "ok - $message\n"; }
$uid=posix_geteuid();$runtime=(string)(getenv('WECONNECT_MARIADB_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid);
if(!str_starts_with($runtime,'/private/tmp/weconnect-mariadb-'.$uid))throw new RuntimeException('Unzulässiges Laufzeitverzeichnis');
if(is_link($runtime) || !is_dir($runtime) || fileowner($runtime)!==$uid)throw new RuntimeException('Local runtime ownership');
if(trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if(realpath($server['datadir'])!==realpath($runtime.'/data') || (int)$server['socket_only']!==1 || $server['events']!=='OFF')throw new RuntimeException('Wrong database instance');
$database='weconnect_lead544_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$migration=App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/544_lead_outlook_addin_wenzel_assignment.sql'));
$run=static function() use($pdo,$migration):void{foreach($migration as $sql)$pdo->exec($sql);};
$seed=static function() use($pdo):void{
    $pdo->exec('DELETE FROM leads');$pdo->exec('DELETE FROM app_tenants');
    $pdo->exec("INSERT INTO app_tenants (id,code) VALUES (1,'wenzel'),(2,'globalmind'),(3,'wecombi')");
    $pdo->exec("INSERT INTO leads (id,tenant_id,source,updated_at) VALUES
        (1085,1,'manual','2026-11-05 08:00:00'),(1086,NULL,'outlook_addin','2026-11-05 09:26:14'),
        (1087,NULL,'outlook_addin','2026-11-05 09:30:00'),(1088,NULL,'outlook_addin','2026-11-05 09:49:16'),
        (1134,NULL,'outlook_addin','2026-11-10 13:10:15'),(1200,2,'manual','2026-11-20 10:00:00')");
};
$state=static fn():array=>$pdo->query('SELECT id,tenant_id,updated_at FROM leads ORDER BY id')->fetchAll(PDO::FETCH_UNIQUE);
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE app_tenants (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, code VARCHAR(32) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec("CREATE TABLE leads (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant_id INT UNSIGNED NULL DEFAULT NULL, source VARCHAR(40) NOT NULL DEFAULT 'manual', updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $seed();$before=$state();
    $run();$after=$state();
    foreach([1086,1088,1134] as $id){
        leadAddinCheck((int)$after[$id]['tenant_id']===1,"Lead $id Wenzel zugeordnet");
        leadAddinCheck($after[$id]['updated_at']===$before[$id]['updated_at'],"Lead $id updated_at unverändert");
    }
    leadAddinCheck($after[1087]['tenant_id']===null,'Nicht genannte unzugeordnete ID bleibt unverändert');
    leadAddinCheck((int)$after[1085]['tenant_id']===1 && (int)$after[1200]['tenant_id']===2,'Bereits zugeordnete Leads unverändert');
    $run();leadAddinCheck($state()===$after,'Zweiter Lauf ändert nichts');
    // Bereits anders zugeordnet (z. B. inzwischen manuell korrigiert): kein Überschreiben.
    $seed();$pdo->exec('UPDATE leads SET tenant_id=2 WHERE id=1088');$run();
    leadAddinCheck((int)$state()[1088]['tenant_id']===2,'Zwischenzeitlich zugeordneter Lead wird nicht überschrieben');
    // Fehlender bzw. mehrdeutiger Mandant „wenzel“: keine Änderung.
    $seed();$pdo->exec("DELETE FROM app_tenants WHERE code='wenzel'");$run();
    leadAddinCheck($state()[1086]['tenant_id']===null,'Ohne Mandant wenzel keine Änderung');
    $seed();$pdo->exec("INSERT INTO app_tenants (id,code) VALUES (9,'wenzel')");$run();
    leadAddinCheck($state()[1086]['tenant_id']===null,'Mehrdeutiger Mandant wenzel ändert nichts');
    echo "lead_outlook_addin_wenzel_migration_mariadb_test: bestanden\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
