<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Core/DatabaseSchema.php';
require_once dirname(__DIR__).'/app/Services/OfferOperationalDataService.php';

use App\Database\MigrationRunner;
use App\Services\OfferOperationalDataService;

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
$database = 'weconnect_repair_test_'.bin2hex(random_bytes(6));
$directory = $runtime.'/migrations-'.bin2hex(random_bytes(6));
mkdir($directory,0700);
$keep = in_array('--keep', $argv, true);
$created = false;
$success = false;
$checks = [];
try {
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created = true;
    $pdo->exec('USE `'.$database.'`');
    $evidencePath = dirname(__DIR__).'/_docs/mandantenfaehigkeit/reparatur-tabellen-ddl-2026-09-17.json';
    $evidence = json_decode((string)file_get_contents($evidencePath), true, 512, JSON_THROW_ON_ERROR);
    // Minimal referenced parents; target tables retain all captured FKs and definitions.
    $pdo->exec('CREATE TABLE customer_addresses (id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE newsletter_campaigns (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE newsletter_recipients (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    foreach (['customers','offers','newsletter_deliveries'] as $table) {
        $ddl = $evidence['tables'][$table];
        repairAssert(str_starts_with($ddl,'CREATE TABLE `'.$table.'`') && !str_contains($ddl,'...'), 'DDL evidence incomplete');
        // phpMyAdmin adds NBSP indentation; remove only at start of lines.
        $ddl = preg_replace('/^[ \t\x{00a0}]+/mu', '  ', $ddl);
        $ddl = preg_replace('/ AUTO_INCREMENT=\d+/', '', $ddl);
        $pdo->exec($ddl);
    }
    $pdo->exec("INSERT INTO customers (id,main_customer_number,name,created_at,updated_at) VALUES (1,'TEST-001','Synthetischer Testkunde',NOW(),NOW()),(2,'TEST-002','Synthetischer Löschtest',NOW(),NOW())");
    $pdo->exec("INSERT INTO offers (id,offer_number,customer_id,title,created_at,updated_at) VALUES (1,'TEST-OFFER-001',1,'Synthetisches Testangebot',NOW(),NOW())");
    $pdo->exec('INSERT INTO newsletter_campaigns (id) VALUES (1)');
    $pdo->exec("INSERT INTO newsletter_deliveries (id,campaign_id,email,created_at,updated_at) VALUES (1,1,'migration-test@example.invalid',NOW(),NOW())");
    $before = [];
    foreach (['customers','offers','newsletter_deliveries'] as $table) { $before[$table] = $pdo->query('SELECT * FROM `'.$table.'` ORDER BY id')->fetchAll(); }
    $files = ['085_offer_downloaded_at.sql','289_newsletter_feedback_customer.sql','303_offer_shippingnet_order_number.sql'];
    $hashes = [];
    foreach ($files as $file) {
        $path = dirname(__DIR__).'/_database/migrations/'.$file;
        $hashes[$file] = hash_file('sha256',$path);
        copy($path,$directory.'/'.$file);
    }
    $runner = new MigrationRunner($pdo,$directory);
    $executed = $runner->migrate();
    repairAssert(array_column($executed,'migration')===$files, 'Only the three selected migrations may run');
    $checks[] = 'Three exact original migrations applied successfully';
    foreach ($before as $table=>$rows) {
        $after = $pdo->query('SELECT * FROM `'.$table.'` ORDER BY id')->fetchAll();
        repairAssert(count($rows)===count($after), 'Row count changed: '.$table);
        foreach ($rows as $i=>$row) { foreach ($row as $column=>$value) { repairAssert($after[$i][$column]===$value,'Original data changed: '.$table.'.'.$column); } }
    }
    repairAssert($pdo->query('SELECT downloaded_at,shippingnet_order_number FROM offers WHERE id=1')->fetch()===['downloaded_at'=>null,'shippingnet_order_number'=>null], 'Historical offer fields must start NULL');
    repairAssert($pdo->query('SELECT customer_id,customer_linked_at,customer_linked_by FROM newsletter_deliveries WHERE id=1')->fetch()===['customer_id'=>null,'customer_linked_at'=>null,'customer_linked_by'=>null], 'Historical customer links must start NULL');
    $checks[] = 'Synthetic existing rows preserved; five new fields NULL';
    $index = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? ORDER BY SEQ_IN_INDEX');
    foreach ([['offers','idx_offers_downloaded_at',['downloaded_at']],['offers','idx_offers_shippingnet_order_number',['shippingnet_order_number']],['newsletter_deliveries','idx_newsletter_delivery_customer',['customer_id','campaign_id']]] as [$table,$name,$columns]) {
        $index->execute([$table,$name]); repairAssert($index->fetchAll(PDO::FETCH_COLUMN)===$columns,'Incorrect index: '.$name);
    }
    $checks[] = 'All three indexes have expected column order';
    $service = new OfferOperationalDataService();
    $result = $service->updateShippingnetOrderNumber($pdo,1,' TEST-SN-001 ');
    repairAssert($result['after']['shippingnet_order_number']==='TEST-SN-001', 'Operational service did not persist normalized value');
    repairAssert($pdo->query('SELECT shippingnet_order_number FROM offers WHERE id=1')->fetchColumn()==='TEST-SN-001', 'Readback failed');
    $service->updateShippingnetOrderNumber($pdo,1,'');
    repairAssert($pdo->query('SELECT shippingnet_order_number FROM offers WHERE id=1')->fetchColumn()===null, 'Empty order number must become NULL');
    $pdo->exec("UPDATE offers SET downloaded_at='2026-09-17 12:00:00' WHERE id=1");
    repairAssert($pdo->query('SELECT downloaded_at FROM offers WHERE id=1')->fetchColumn()==='2026-09-17 12:00:00','Download timestamp round trip failed');
    $checks[] = 'Shipping.net service save/clear and download timestamp round trip';
    try { $pdo->exec('UPDATE newsletter_deliveries SET customer_id=999999 WHERE id=1'); throw new LogicException('FK accepted absent customer'); }
    catch (PDOException $e) { repairAssert(($e->errorInfo[1] ?? null)===1452,'Unexpected FK failure'); }
    $pdo->exec('UPDATE newsletter_deliveries SET customer_id=2,customer_linked_at=NOW(),customer_linked_by=7 WHERE id=1');
    $pdo->exec('DELETE FROM customers WHERE id=2');
    repairAssert($pdo->query('SELECT customer_id FROM newsletter_deliveries WHERE id=1')->fetchColumn()===null,'ON DELETE SET NULL not effective');
    $checks[] = 'Customer FK rejects orphan and sets NULL on deletion';
    repairAssert($runner->migrate()===[], 'Ledger-controlled repeat must be a no-op');
    $checks[] = 'Second selected runner execution performs no migration';
    // Raw SQL without ledger protection is deliberately not treated as repeatable.
    try {
        foreach (MigrationRunner::splitStatements((string)file_get_contents($directory.'/289_newsletter_feedback_customer.sql')) as $statement) { $pdo->exec($statement); }
        throw new LogicException('Raw migration 289 unexpectedly repeatable');
    } catch (PDOException $e) { repairAssert(($e->errorInfo[1] ?? null)===1060,'Expected duplicate-column rejection on raw repeat'); }
    $checks[] = 'Raw repeat of migration 289 rejected; no blanket rerun authorized';
    $success = true;
    echo json_encode(['status'=>'passed','executed_at'=>gmdate('c'),'server'=>$server,'database'=>$database,'retained'=>$keep,'ddl_sha256'=>hash_file('sha256',$evidencePath),'migration_sha256'=>$hashes,'checks'=>$checks,'limitations'=>['Synthetic small dataset; no concurrency, production volume or lock-duration proof','Only three full target DDLs; three referenced parents are minimal stubs','No complete WeConnect application, mail, cron or Microsoft integration executed','macOS case-insensitive filesystem; production Linux differs']],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
} finally {
    if ($created && !($keep && $success)) { $pdo->exec('DROP DATABASE `'.$database.'`'); }
    foreach (glob($directory.'/*') ?: [] as $file) { unlink($file); }
    rmdir($directory);
}
