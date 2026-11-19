<?php
declare(strict_types=1);

// Nutzerauftrag 12.11.2026: Status „prepared“ und einstellbare Bearbeitungssperre je Angebotsstatus.
// Verbindet sich ausschließlich mit der isolierten lokalen MariaDB (Socket), nie mit .env.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});

use App\Core\Database;
use App\Database\MigrationRunner;
use App\Services\OfferEditLockService;
use App\Services\OfferStatusService as Status;

function lockAssert(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
lockAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
lockAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only')->fetch();
lockAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not the isolated local instance');

// Ohne geöffnete gemeinsame Verbindung: bisheriges Verhalten, kein Verbindungsaufbau.
lockAssert(Database::currentPdo() === null, 'Test must not open the shared connection');
foreach (['draft','prepared','In Vorbereitung','calculation','review'] as $key) { lockAssert(Status::isEditLocked($key) === false, 'Default editable '.$key); }
foreach (['created','approval_pending','approved','sent','accepted','not_offered',''] as $key) { lockAssert(Status::isEditLocked($key) === true, 'Default locked '.$key); }
lockAssert(Database::currentPdo() === null, 'isEditLocked opened a connection');

$database = 'weconnect_offer_status_lock_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$database.'`');
    // Produktiver sql_mode (lesend geprüft 12.11.2026): kein Strict-Mode.
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    // Schema wie produktiv (SHOW CREATE TABLE / COLUMN_TYPE vom 12.11.2026), synthetische Daten.
    $pdo->exec("CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY, status ENUM('draft','created','calculation','review','approval_pending','approved','sent','delivered','downloaded','viewed','change_requested','accepted','rejected','expired','cancelled','archived') NOT NULL DEFAULT 'draft') ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_statuses (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, status_key VARCHAR(80) NOT NULL UNIQUE, label VARCHAR(160) NOT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, is_active TINYINT(1) NOT NULL DEFAULT 1, is_final TINYINT(1) NOT NULL DEFAULT 0, reminder_customer_enabled TINYINT(1) NOT NULL DEFAULT 0, reminder_sales_enabled TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at) VALUES
        ('draft','Entwurf',10,1,0,0,0,NOW(),NOW()),('prepared','In Vorbereitung',11,1,0,0,0,'2026-11-12 12:24:23','2026-11-12 12:24:23'),
        ('created','Angelegt',20,1,0,0,0,NOW(),NOW()),('sent','Versendet',30,1,0,0,1,NOW(),NOW()),('accepted','Angenommen',80,1,1,0,1,NOW(),NOW())");
    $pdo->exec("INSERT INTO offers (id,status) VALUES (1,'draft'),(2,'sent'),(3,'accepted')");

    // Vor der Migration: Ursache des produktiven Leerstatus reproduzieren, Code bleibt beim alten Verhalten.
    $pdo->exec("UPDATE offers SET status='prepared' WHERE id=1");
    lockAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn() === '', 'Pre-migration ENUM should store empty status (reproduction)');
    $pdo->exec("UPDATE offers SET status='draft' WHERE id=1");
    lockAssert(Status::editLocks($pdo) === [], 'No lock values before migration');
    lockAssert(Status::isEditLocked('prepared', $pdo) === false && Status::isEditLocked('sent', $pdo) === true, 'Pre-migration defaults');
    $form = ['status_key'=>['draft','prepared','sent'],'label'=>['Entwurf','In Vorbereitung','Versendet'],'sort_order'=>[10,11,30],'is_active'=>[0=>'on',1=>'on',2=>'on'],'reminder_sales_enabled'=>[2=>'on'],'is_edit_locked_present'=>'1','is_edit_locked'=>[0=>'on']];
    Status::save($pdo, $form); // Spalte fehlt noch: Sperrwerte werden ignoriert, Speichern funktioniert wie bisher.
    lockAssert(!array_key_exists('is_edit_locked', $pdo->query("SELECT * FROM offer_statuses WHERE status_key='draft'")->fetch()), 'Column must not exist yet');

    // Migration zweimal ausführen (wiederholbar).
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/504_offer_status_prepared_edit_lock.sql');
    for ($run = 0; $run < 2; $run++) { foreach (MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    \App\Core\DatabaseSchema::forget($pdo);
    $type = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offers' AND COLUMN_NAME='status'")->fetchColumn();
    lockAssert($type === "enum('draft','created','calculation','review','approval_pending','approved','sent','delivered','downloaded','viewed','change_requested','accepted','rejected','expired','cancelled','archived','prepared')", 'ENUM after migration: '.$type);
    lockAssert($pdo->query('SELECT GROUP_CONCAT(id,":",status ORDER BY id) FROM offers')->fetchColumn() === '1:draft,2:sent,3:accepted', 'Existing statuses unchanged');
    $prepared = $pdo->query("SELECT label,sort_order,created_at,is_edit_locked FROM offer_statuses WHERE status_key='prepared'")->fetch();
    lockAssert($prepared === ['label'=>'In Vorbereitung','sort_order'=>11,'created_at'=>'2026-11-12 12:24:23','is_edit_locked'=>null], 'Existing prepared row untouched: '.json_encode($prepared));
    lockAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_statuses WHERE is_edit_locked IS NOT NULL')->fetchColumn() === 0, 'No lock values set by migration');
    $pdo->exec("DELETE FROM offer_statuses WHERE status_key='prepared'");
    foreach (MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); }
    lockAssert($pdo->query("SELECT CONCAT(label,'|',sort_order,'|',is_active,'|',is_final) FROM offer_statuses WHERE status_key='prepared'")->fetchColumn() === 'Vorbereitet|11|1|0', 'Missing prepared row created');
    $pdo->exec("UPDATE offer_statuses SET label='In Vorbereitung' WHERE status_key='prepared'");

    // Nach der Migration: „prepared“ wird gespeichert, Verhalten unverändert bis zum Speichern der Einstellungen.
    $pdo->exec("UPDATE offers SET status='prepared' WHERE id=1");
    lockAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn() === 'prepared', 'prepared stored after migration');
    $fresh = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    lockAssert(Status::editLocks($fresh) === [], 'NULL lock values use defaults');
    lockAssert(Status::isEditLocked('prepared', $fresh) === false && Status::isEditLocked('created', $fresh) === true && Status::isEditLocked('sent', $fresh) === true, 'Defaults after migration');
    foreach ($fresh->query('SELECT * FROM offer_statuses')->fetchAll() as $row) {
        lockAssert(Status::rowEditLocked($row) === !in_array($row['status_key'], ['draft','prepared'], true), 'Settings view value '.$row['status_key']);
    }

    // Einstellungen speichern: Entwurf sperren, Versendet entsperren; Cache wird beim Speichern verworfen.
    $form['status_key'][] = 'created'; $form['label'][] = 'Angelegt'; $form['sort_order'][] = 20; $form['is_active'][3] = 'on'; $form['is_edit_locked'][3] = 'on';
    Status::save($fresh, $form);
    lockAssert(Status::isEditLocked('draft', $fresh) === true, 'Saved lock for draft');
    lockAssert(Status::isEditLocked('prepared', $fresh) === false, 'Saved unlock for prepared');
    lockAssert(Status::isEditLocked('sent', $fresh) === false, 'Saved unlock for sent');
    lockAssert(Status::isEditLocked('created', $fresh) === true, 'Saved lock for created');
    lockAssert(Status::isEditLocked('accepted', $fresh) === true, 'Unsaved row keeps default');
    lockAssert(Status::isEditLocked('unknown_custom', $fresh) === true, 'Unknown status locked');
    $row = $fresh->query("SELECT reminder_sales_enabled,is_active FROM offer_statuses WHERE status_key='sent'")->fetch();
    lockAssert((int)$row['reminder_sales_enabled'] === 1 && (int)$row['is_active'] === 1, 'Other switches saved as before');
    // Neuer Status aus der leeren Formularzeile: Checkbox standardmäßig gesetzt -> gesperrt.
    Status::save($fresh, ['status_key'=>['custom_new'],'label'=>['Neu'],'sort_order'=>[200],'is_active'=>[0=>'on'],'is_edit_locked_present'=>'1','is_edit_locked'=>[0=>'on']]);
    lockAssert(Status::isEditLocked('custom_new', $fresh) === true, 'New status locked by checkbox');
    // Älteres offenes Formular ohne Sperrspalte: gespeicherte Sperrwerte bleiben unverändert.
    Status::save($fresh, ['status_key'=>['draft','sent'],'label'=>['Entwurf','Versendet'],'sort_order'=>[10,30],'is_active'=>[0=>'on',1=>'on']]);
    lockAssert($fresh->query("SELECT GROUP_CONCAT(status_key,':',is_edit_locked ORDER BY status_key) FROM offer_statuses WHERE status_key IN ('draft','sent')")->fetchColumn() === 'draft:1,sent:0', 'Form without lock field keeps values');

    // Sperrgrund benennt auch Status außerhalb der bisherigen festen Liste lesbar.
    lockAssert(OfferEditLockService::reason(['status'=>'created']) === 'Status „Angelegt“', 'Reason label for created');

    // Request-Cache: ein Abfragestand je Verbindung.
    $counter = new class('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]) extends PDO {
        public int $queries = 0;
        public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { $this->queries++; return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args); }
    };
    foreach (['draft','sent','prepared','created','accepted','draft','sent'] as $key) { Status::isEditLocked($key, $counter); }
    lockAssert($counter->queries <= 2, 'Lock map read once per connection, queries: '.$counter->queries);
    echo "offer status edit lock MariaDB test passed\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
