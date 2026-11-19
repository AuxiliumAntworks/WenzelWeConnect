<?php
declare(strict_types=1);
// Migration 507: verwaiste Matrixzellen (offer_matrix_row_id = change_logs-ID) werden genau der protokollierten
// Matrixzeile zugeordnet; nicht belegte Fälle bleiben unverändert; Wiederholung ändert nichts;
// danach kopiert OfferFreightCloneService das Angebot. Nur isolierte lokale MariaDB, synthetische Daten.

spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($path)) require_once $path;
    }
});
function relinkAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
relinkAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
relinkAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false];
$admin = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
relinkAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_cell_relink_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4', $user, '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $pdo->withoutAudit(static function() use ($pdo): void {
        // Strukturen entsprechen dem Produktivstand 17.11.2026 (SHOW CREATE TABLE), auf benötigte Spalten reduziert.
        $pdo->exec('CREATE TABLE change_logs (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, event_type VARCHAR(120) NOT NULL DEFAULT "change.updated", entity_type VARCHAR(120) NULL, entity_id VARCHAR(190) NULL, table_name VARCHAR(120) NULL, record_id VARCHAR(190) NULL, url VARCHAR(500) NULL, method VARCHAR(12) NULL, ip_address VARCHAR(64) NULL, user_agent VARCHAR(500) NULL, before_data LONGTEXT NULL, after_data LONGTEXT NULL, changed_fields LONGTEXT NULL, meta_data LONGTEXT NULL, reverted_by INT UNSIGNED NULL, reverted_at DATETIME NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB AUTO_INCREMENT=3500000');
        $pdo->exec('CREATE TABLE offer_freight_matrices (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, offer_id INT NOT NULL, block_instance_id INT NULL, source_tariff_set_id INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL, KEY idx_offer_freight_matrices_offer (offer_id))');
        $pdo->exec('CREATE TABLE offer_freight_matrix_rows (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, offer_matrix_id INT NOT NULL, source_price_row_id INT NULL, row_label VARCHAR(255) NOT NULL, pallet_count INT NULL, quantity_from DECIMAL(12,2) NULL, quantity_to DECIMAL(12,2) NULL, sort_order INT NOT NULL DEFAULT 100, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL, hint_text VARCHAR(500) NULL, KEY idx_offer_freight_matrix_rows_matrix (offer_matrix_id))');
        $pdo->exec('CREATE TABLE offer_freight_matrix_cells (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, offer_matrix_id INT NOT NULL, offer_matrix_row_id INT NOT NULL, source_zone_id INT NULL, source_offer_line_id INT NULL, zone_no INT NOT NULL, zone_label VARCHAR(120) NULL, price DECIMAL(12,2) NOT NULL DEFAULT 0.00, currency VARCHAR(10) NOT NULL DEFAULT "EUR", created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL, KEY idx_offer_freight_matrix_cells_matrix (offer_matrix_id), KEY idx_offer_freight_matrix_cells_row (offer_matrix_row_id))');
        $pdo->exec('CREATE TABLE offer_freight_tariff_lines (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, offer_id INT NOT NULL, block_instance_id INT NULL, tariff_set_id INT NULL, zone_id INT NULL, price_row_id INT NULL, net_price DECIMAL(12,2) NULL, created_at DATETIME NULL, updated_at DATETIME NULL)');
        $pdo->exec('CREATE TABLE offer_freight_price_adjustments (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, offer_id INT NOT NULL, block_instance_id INT NULL, offer_matrix_id INT NULL)');
        // Matrix 1 (Angebot 10, Baustein 100): zwei Zeilen, Zellen verweisen auf die change_logs-IDs der Zeilen.
        $pdo->exec("INSERT INTO offer_freight_matrices (id,offer_id,block_instance_id,source_tariff_set_id) VALUES (1,10,100,5),(2,20,200,6)");
        $pdo->exec("INSERT INTO offer_freight_matrix_rows (id,offer_matrix_id,source_price_row_id,row_label,sort_order) VALUES (11,1,501,'1 PAL',10),(12,1,502,'2 PAL',20),(21,2,601,'1 PAL',10)");
        $pdo->exec("INSERT INTO change_logs (id,table_name,record_id,created_at) VALUES (3500233,'offer_freight_matrix_rows','11',NOW()),(3500243,'offer_freight_matrix_rows','12',NOW()),(3500300,'offer_freight_matrix_rows','12',NOW()),(3500400,'offers','11',NOW())");
        $pdo->exec("INSERT INTO offer_freight_tariff_lines (id,offer_id,block_instance_id,tariff_set_id,zone_id,price_row_id,net_price) VALUES (1001,10,100,5,7,501,85.00),(1002,10,100,5,8,502,95.50),(1003,10,100,5,7,502,70.00),(1004,10,100,5,8,501,60.00),(2001,20,200,6,9,601,40.00)");
        $pdo->exec("INSERT INTO offer_freight_matrix_cells (id,offer_matrix_id,offer_matrix_row_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,updated_at) VALUES
            (1,1,3500233,7,1001,1,'Zone 1',85.00,'2026-10-23 12:51:10'),
            (2,1,3500243,8,1002,2,'Zone 2',95.50,'2026-10-23 12:51:10'),
            (3,1,3500243,7,1003,1,'Zone 1',71.00,'2026-10-23 12:51:10'),
            (4,1,3500400,8,1004,2,'Zone 2',60.00,'2026-10-23 12:51:10'),
            (5,2,21,9,2001,1,'Zone 1',40.00,'2026-10-23 12:51:10')");
    });
    $row = static fn(int $id): int => (int)$pdo->query('SELECT offer_matrix_row_id FROM offer_freight_matrix_cells WHERE id='.$id)->fetchColumn();
    $before = $pdo->query('SELECT id,offer_matrix_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at,updated_at FROM offer_freight_matrix_cells ORDER BY id')->fetchAll();

    $runner = new App\Database\MigrationRunner($pdo, (function(): string {
        $dir = sys_get_temp_dir().'/weconnect-507-'.bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        copy(dirname(__DIR__).'/_database/migrations/507_offer_freight_matrix_cell_row_relink.sql', $dir.'/507_offer_freight_matrix_cell_row_relink.sql');
        return $dir;
    })());
    relinkAssert(count($runner->migrate(true)) === 1 && $row(1) === 3500233, 'Dry-run must list the migration without changes');
    relinkAssert(count($runner->migrate()) === 1, 'Migration must run once');

    relinkAssert($row(1) === 11 && $row(2) === 12, 'Proven orphan cells must point to the logged matrix row');
    relinkAssert($row(3) === 3500243, 'Price mismatch against the source line must stay unchanged');
    relinkAssert($row(4) === 3500400, 'Change log of another table must stay unchanged');
    relinkAssert($row(5) === 21, 'Healthy cell must stay unchanged');
    $after = $pdo->query('SELECT id,offer_matrix_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at,updated_at FROM offer_freight_matrix_cells ORDER BY id')->fetchAll();
    relinkAssert($before === $after, 'Only offer_matrix_row_id may change (prices, zones, timestamps unchanged)');

    // Wiederholung des Inhalts ändert nichts.
    $sql = file_get_contents(dirname(__DIR__).'/_database/migrations/507_offer_freight_matrix_cell_row_relink.sql');
    $changed = 0;
    foreach (App\Database\MigrationRunner::splitStatements($sql) as $statement) {
        $result = $pdo->exec($statement);
        if (stripos(ltrim($statement), 'UPDATE') === 0) $changed = (int)$result;
    }
    relinkAssert($changed === 0 && $row(1) === 11 && $row(3) === 3500243, 'Repeated migration must not change anything');

    // Fachliche Wirkung: Matrix 2 (gesund) und die reparierten Zellen von Matrix 1 sind nun kopierbar,
    // die nicht belegten Zellen 3/4 bleiben bewusst ein Abbruchgrund.
    $pdo->exec('DELETE FROM offer_freight_matrix_cells WHERE id IN (3,4)');
    $pdo->beginTransaction();
    try {
        App\Services\OfferFreightCloneService::copy($pdo, 10, 30, [100=>300], 1);
        $copied = (int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells c JOIN offer_freight_matrices m ON m.id=c.offer_matrix_id LEFT JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id AND r.offer_matrix_id=c.offer_matrix_id WHERE m.offer_id=30 AND r.id IS NOT NULL')->fetchColumn();
        relinkAssert($copied === 2, 'Clone must copy both repaired cells with valid row links');
    } finally { $pdo->rollBack(); }

    echo "offer_freight_matrix_cell_row_relink_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
