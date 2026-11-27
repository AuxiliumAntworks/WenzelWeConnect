<?php
declare(strict_types=1);

// Gesamtprüfung 23.11.2026, Paket 2: Migration 537 (offers.status / offer_blocks.block_type als VARCHAR) und
// serverseitige Statusprüfung im Angebotsformular. Produktiver sql_mode (nicht strikt), native Prepares.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
use App\Core\DatabaseSchema;
use App\Database\MigrationRunner;
use App\Services\OfferFormSaveService;

function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
check(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
check((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() === 1, 'Socket-only instance');
$db = 'weconnect_p2_varchar_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    // Spaltendefinitionen wie Produktion 23.11.2026.
    $pdo->exec("CREATE TABLE offers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, status ENUM('draft','created','calculation','review','approval_pending','approved','sent','delivered','downloaded','viewed','change_requested','accepted','rejected','expired','cancelled','archived','prepared') NOT NULL DEFAULT 'draft', updated_at DATETIME NULL, KEY idx_offers_status (status)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE offer_blocks (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(190) NULL, block_type ENUM('cover','intro_text','freight_table','route','surcharge','contact','terms','note','qr_link','validity','custom') NOT NULL DEFAULT 'custom', updated_at DATETIME NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE offer_statuses (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, status_key VARCHAR(80) NOT NULL UNIQUE, label VARCHAR(120) NOT NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO offer_statuses (status_key,label) VALUES ('draft','Entwurf'),('sent','Versendet'),('not_offered','Nicht angeboten'),('prepared','In Vorbereitung')");

    // Ausgangslage reproduzieren: not_offered bzw. content werden ohne Fehler zu ''.
    $pdo->exec("INSERT INTO offers (id,status) VALUES (1,'sent'),(2,'prepared'),(3,'draft')");
    $pdo->prepare('UPDATE offers SET status=? WHERE id=3')->execute(['not_offered']);
    check($pdo->query('SELECT status FROM offers WHERE id=3')->fetchColumn() === '', 'Ausgangsfehler reproduziert: not_offered wird leer');

    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/537_offer_status_block_type_varchar.sql');
    preg_match_all("/UPDATE offer_blocks SET block_type = '([a-z_]+)' WHERE id = (\\d+) AND block_type = '' AND code = '([^']+)';/", $migration, $m, PREG_SET_ORDER);
    check(count($m) === 33, 'Migration enthält 33 Bausteinkorrekturen');
    $insert = $pdo->prepare('INSERT INTO offer_blocks (id,code,block_type,updated_at) VALUES (?,?,?,?)');
    foreach ($m as $i => [$all, $type, $id, $code]) {
        // Erster Baustein mit abweichendem Code: Schutzfall, darf nicht verändert werden.
        $insert->execute([(int)$id, $i === 0 ? 'abweichender.code' : $code, $type, '2026-01-01 00:00:00']);
    }
    $insert->execute([52, 'wenzel.booking_contact_placeholder', 'contact', '2026-01-01 00:00:00']);
    check((int)$pdo->query("SELECT COUNT(*) FROM offer_blocks WHERE block_type=''")->fetchColumn() === 33, 'Ausgangsfehler reproduziert: 33 leere Bausteintypen');

    foreach ([1, 2] as $run) {
        foreach (MigrationRunner::splitStatements($migration) as $statement) { $pdo->exec($statement); }
        $col = $pdo->query("SELECT COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offers' AND COLUMN_NAME='status'")->fetch();
        check($col['COLUMN_TYPE'] === 'varchar(80)' && $col['IS_NULLABLE'] === 'NO' && $col['COLUMN_DEFAULT'] === "'draft'" && $col['COLLATION_NAME'] === 'utf8mb4_unicode_ci', "Lauf $run: offers.status VARCHAR(80) NOT NULL DEFAULT draft");
        $col = $pdo->query("SELECT COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_blocks' AND COLUMN_NAME='block_type'")->fetch();
        check($col['COLUMN_TYPE'] === 'varchar(40)' && $col['IS_NULLABLE'] === 'NO' && $col['COLUMN_DEFAULT'] === "'custom'", "Lauf $run: block_type VARCHAR(40) NOT NULL DEFAULT custom");
        check((int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offers' AND INDEX_NAME='idx_offers_status'")->fetchColumn() === 1, "Lauf $run: Statusindex bleibt");
        $statuses = $pdo->query('SELECT id,status FROM offers ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        check($statuses === [1 => 'sent', 2 => 'prepared', 3 => ''], "Lauf $run: Bestandsstatus unverändert");
        foreach ($m as $i => [$all, $type, $id, $code]) {
            $row = $pdo->query('SELECT block_type,updated_at FROM offer_blocks WHERE id='.(int)$id)->fetch();
            $expected = $i === 0 ? '' : $type;
            check($row['block_type'] === $expected && $row['updated_at'] === '2026-01-01 00:00:00', "Lauf $run: Baustein $id korrekt ($expected)");
        }
        check($pdo->query('SELECT block_type FROM offer_blocks WHERE id=52')->fetchColumn() === 'contact', "Lauf $run: gültige Bestandstypen unverändert");
    }
    // Nach der Umstellung werden gepflegte Schlüssel vollständig gespeichert.
    $pdo->prepare('UPDATE offers SET status=? WHERE id=3')->execute(['not_offered']);
    check($pdo->query('SELECT status FROM offers WHERE id=3')->fetchColumn() === 'not_offered', 'not_offered wird gespeichert');
    $pdo->prepare('UPDATE offer_blocks SET block_type=? WHERE id=52')->execute(['content']);
    check($pdo->query('SELECT block_type FROM offer_blocks WHERE id=52')->fetchColumn() === 'content', 'content wird gespeichert');

    // Formularprüfung: nur gepflegte Schlüssel oder bisheriger Status.
    DatabaseSchema::forget($pdo);
    $accept = (new ReflectionClass(OfferFormSaveService::class))->getMethod('acceptedStatus');
    $cases = [
        ['not_offered', 'sent', 'not_offered'],   // gepflegter Schlüssel
        ['delivered', 'delivered', 'delivered'],  // bisheriger (nicht gepflegter) Status bleibt möglich
        ['frei_erfunden', 'sent', 'sent'],        // unbekannt: bisheriger Status bleibt
        ['frei_erfunden', '', 'draft'],           // unbekannt bei Neuanlage: Entwurf
        ['', 'prepared', 'prepared'],             // leer: bisheriger Status bleibt
        ['draft', '', 'draft'],
    ];
    foreach ($cases as [$requested, $current, $expected]) {
        $got = $accept->invoke(null, $pdo, $requested, $current);
        check($got === $expected, "acceptedStatus($requested,$current) = $got, erwartet $expected");
    }
    echo "offer_status_block_type_varchar_mariadb_test: OK (Fehler reproduziert, Migration zweimal, 33 Bausteine, Schutzfall, Formularprüfung 6 Fälle)\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
