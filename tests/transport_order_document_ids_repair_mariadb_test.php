<?php
declare(strict_types=1);

// Migration 536 (Gesamtprüfung 23.11.2026): Dokumentverweise der Transportaufträge aus change_logs reparieren.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    }
});
use App\Database\MigrationRunner;

function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
check(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
check((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() === 1, 'Socket-only instance');
$db = 'weconnect_transport_doc_repair_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    // Relevante Spalten mit den Produktivtypen (SHOW CREATE TABLE, 23.11.2026).
    foreach ([
        "CREATE TABLE public_transport_order_parts (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, position_no INT UNSIGNED NOT NULL, fields_json LONGTEXT NOT NULL, notes_json TEXT NOT NULL, extracted_json LONGTEXT NOT NULL, order_document_id BIGINT UNSIGNED NOT NULL, delivery_document_id BIGINT UNSIGNED NOT NULL, UNIQUE KEY uq_transport_position (request_id,position_no)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE public_lead_requests (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, token VARCHAR(80) NOT NULL, lead_id BIGINT UNSIGNED DEFAULT NULL, UNIQUE KEY token (token), KEY idx_public_lead_requests_lead (lead_id)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE lead_documents (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, lead_id BIGINT UNSIGNED NOT NULL, original_name VARCHAR(255) NOT NULL, stored_name VARCHAR(255) NOT NULL, mime_type VARCHAR(120) NULL, file_size BIGINT UNSIGNED NULL, storage_path VARCHAR(500) NULL, created_at DATETIME NOT NULL, KEY idx_lead_documents_lead (lead_id,created_at,id)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE change_logs (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, event_type VARCHAR(120) NOT NULL DEFAULT 'change.updated', entity_type VARCHAR(120) NULL, entity_id VARCHAR(190) NULL, table_name VARCHAR(120) NULL, record_id VARCHAR(190) NULL, created_at DATETIME NOT NULL, KEY idx_change_logs_table_record (table_name,record_id)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $statement) { $pdo->exec($statement); }
    // Leads 10 und 20; Anfrage 1 -> Lead 10, Anfrage 2 -> Lead 20.
    $pdo->exec("INSERT INTO public_lead_requests (id,token,lead_id) VALUES (1,'t1',10),(2,'t2',20)");
    $doc = $pdo->prepare("INSERT INTO lead_documents (id,lead_id,original_name,stored_name,mime_type,file_size,storage_path,created_at) VALUES (?,?,?,?,'application/pdf',1,'x',NOW())");
    foreach ([[62,10,'p1-order.pdf'],[63,10,'p1-delivery.pdf'],[64,10,'p2-order.pdf'],[65,10,'p2-delivery.pdf'],[70,20,'p3-order.pdf'],[71,20,'p3-delivery.pdf'],[72,10,'p5-order.pdf'],[73,10,'p5-delivery.pdf']] as $d) { $doc->execute([$d[0],$d[1],'Dok',$d[2]]); }
    $log = $pdo->prepare("INSERT INTO change_logs (id,event_type,entity_type,entity_id,table_name,record_id,created_at) VALUES (?,?,'lead_documents',?,'lead_documents',?,NOW())");
    foreach ([[9001,62],[9002,63],[9003,64],[9004,65],[9005,70],[9006,71],[9007,73],[9008,72]] as $l) { $log->execute([$l[0],'db.insert',(string)$l[1],(string)$l[1]]); }
    $pdo->exec("INSERT INTO change_logs (id,event_type,entity_type,entity_id,table_name,record_id,created_at) VALUES (9010,'db.update','lead_documents','64','lead_documents','64',NOW())");
    $part = $pdo->prepare('INSERT INTO public_transport_order_parts (id,request_id,position_no,fields_json,notes_json,extracted_json,order_document_id,delivery_document_id) VALUES (?,?,?,\'{}\',\'\',\'{}\',?,?)');
    foreach ([
        [1,1,1,9001,9002],   // Regelfall: beide aus change_logs reparierbar
        [2,1,2,64,65],       // bereits korrekt: unverändert
        [3,1,3,9005,9006],   // change_logs zeigt auf Dokumente von Lead 20, Anfrage gehört Lead 10: unverändert
        [4,1,4,9007,9008],   // Art vertauscht (order -> delivery-Datei): unverändert
        [5,1,5,9999,9010],   // kein change_logs-Eintrag bzw. kein db.insert: unverändert
    ] as $p) { $part->execute($p); }
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/536_transport_order_document_ids_repair.sql');
    $state = fn() => $pdo->query('SELECT id,order_document_id o,delivery_document_id d FROM public_transport_order_parts ORDER BY id')->fetchAll(PDO::FETCH_UNIQUE);
    $before = $state();
    foreach ([1, 2] as $run) {
        foreach (MigrationRunner::splitStatements($migration) as $statement) { $pdo->exec($statement); }
        $after = $state();
        check((int)$after[1]['o'] === 62 && (int)$after[1]['d'] === 63, "Lauf $run: Regelfall repariert");
        foreach ([2, 3, 4, 5] as $id) { check($after[$id] === $before[$id], "Lauf $run: Schutzfall $id unverändert"); }
    }
    check((int)$pdo->query('SELECT @@SESSION.lock_wait_timeout')->fetchColumn() !== 5, 'lock_wait_timeout zurückgesetzt');
    echo "transport_order_document_ids_repair_mariadb_test: OK (Regelfall repariert, 4 Schutzfälle unverändert, wiederholbar)\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
