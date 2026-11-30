<?php
declare(strict_types=1);
/**
 * 30.11.2026 (Angebots-PDF-Laufzeit, alle Mandanten): Lesezugriffe auf Strukturregeln und Leistungskatalog setzen keine
 * wirkungslosen Schreibanweisungen mehr ab. Ergebnis in der Datenbank unverändert:
 * - OfferStructureService::rules(): fehlende Standardbereiche werden angelegt, abweichende Reihenfolgen korrigiert,
 *   bereits korrekte Bereiche nicht beschrieben (auch updated_at bleibt).
 * - OfferServiceCatalogService::schemaEnsure(): ENUM-/Spaltenpflege einmal je Verbindung statt je Katalogaufruf.
 * Gibt am Ende einen Fingerabdruck des Regelstands aus (Vergleich mit dem Ausgangsstand: WC_COMPARE_ONLY=1).
 * Läuft ausschließlich gegen die isolierte lokale MariaDB (tools/local-test/mariadb.sh start).
 */
require dirname(__DIR__).'/vendor/autoload.php';
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Services\OfferServiceCatalogService;
use App\Services\OfferStructureService;

function noopAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$compareOnly = getenv('WC_COMPARE_ONLY') === '1';

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
noopAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid
    && trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Isolierte Datenbank erforderlich.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$server = $pdo->query('SELECT @@datadir d, @@skip_networking n')->fetch();
noopAssert(realpath($server['d']) === realpath($runtime.'/data') && (int)$server['n'] === 1, 'Keine Produktivdatenbank.');
$db = 'weconnect_readnoop_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
(new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
$status = static function () use ($pdo): array {
    $rows = $pdo->query("SHOW SESSION STATUS WHERE Variable_name IN ('Com_insert','Com_update','Com_alter_table')")->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_map('intval', $rows);
};
$delta = static function (array $before) use ($status): array {
    $after = $status(); $out = [];
    foreach ($after as $k => $v) $out[$k] = $v - ($before[$k] ?? 0);
    return $out;
};
$state = static fn(): array => $pdo->query('SELECT area_key,label,COALESCE(parent_key,"") parent_key,sort_order,numbering_enabled,is_superblock,is_active,updated_at FROM offer_structure_rules ORDER BY area_key')->fetchAll();
$fingerprint = static fn(array $rows): string => hash('sha256', json_encode(array_map(static function (array $r): array { unset($r['updated_at']); return $r; }, $rows)));
try {
    $pdo->exec('USE `'.$db.'`');
    DatabaseSchema::forget($pdo);

    // 1) Erstanlage und Normalisierung wie bisher.
    OfferStructureService::rules(true);
    $initial = $state();
    noopAssert(count($initial) > 10, 'Standardbereiche nicht angelegt.');

    // 2) Erneuter Lesezugriff auf korrekten Stand: keine Schreibanweisung, updated_at unverändert.
    $pdo->exec('UPDATE offer_structure_rules SET updated_at=\'2026-01-01 00:00:00\'');
    $before = $status();
    OfferStructureService::rules(true);
    $writes = $delta($before);
    echo 'rules() auf korrektem Stand: INSERT '.$writes['Com_insert'].', UPDATE '.$writes['Com_update']."\n";
    if (!$compareOnly) noopAssert($writes['Com_insert'] === 0 && $writes['Com_update'] === 0, 'Wirkungslose Schreibanweisungen im Lesepfad.');
    noopAssert(count(array_filter($state(), static fn(array $r): bool => $r['updated_at'] !== '2026-01-01 00:00:00')) === 0, 'Korrekte Bereiche wurden beschrieben.');

    // 3) Abweichender Stand: fehlender Standardbereich, verschobene Reihenfolge → gleiche Korrektur wie bisher.
    $pdo->exec("DELETE FROM offer_structure_rules WHERE area_key='general'");
    $pdo->exec("UPDATE offer_structure_rules SET sort_order=5 WHERE area_key='terms'");
    $pdo->exec("UPDATE offer_structure_rules SET sort_order=sort_order+3 WHERE area_key IN ('rail','air')");
    OfferStructureService::rules(true);
    $repaired = $state();
    noopAssert(in_array('general', array_column($repaired, 'area_key'), true), 'Fehlender Standardbereich nicht ergänzt.');
    $changed = array_column(array_filter($repaired, static fn(array $r): bool => $r['updated_at'] !== '2026-01-01 00:00:00'), 'area_key');
    sort($changed);
    echo 'Fingerabdruck Regelstand: '.$fingerprint($repaired).' (geändert: '.implode(',', $changed).")\n";
    // Ergebnis des bisherigen Codes (Ausgangsstand 30.11.2026, WC_COMPARE_ONLY=1) für denselben Ablauf.
    if (!$compareOnly) noopAssert($fingerprint($repaired) === '64b4ef023933556e5ffabb06e2367385b0977527dffe1dbc84099156fa82013c', 'Korrektur weicht vom bisherigen Ergebnis ab.');

    // 4) Katalog-Schemapflege einmal je Verbindung, Wirkung unverändert.
    $pdo->exec("CREATE TABLE offer_service_categories (code VARCHAR(80) NOT NULL PRIMARY KEY, name VARCHAR(160) NOT NULL, description TEXT NULL,
        sort_order INT NOT NULL DEFAULT 100, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NULL, updated_at DATETIME NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_service_options (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, description TEXT NULL,
        transit_time VARCHAR(190) NULL, price_mode ENUM('absolute','percent') NOT NULL DEFAULT 'absolute', price_value DECIMAL(12,2) NULL,
        countries_json TEXT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 100) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offer_service_options(title,transit_time) VALUES('24h Österreich','24 Stunden')");
    DatabaseSchema::forget($pdo);
    $before = $status();
    for ($i = 0; $i < 14; $i++) OfferServiceCatalogService::centralServices();
    $ddl = $delta($before)['Com_alter_table'];
    $enum = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_service_options' AND COLUMN_NAME='price_mode'")->fetchColumn();
    $columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_service_options'")->fetchAll(PDO::FETCH_COLUMN);
    echo "14 Katalogaufrufe: ALTER TABLE $ddl\n";
    noopAssert(str_contains($enum, "'per_package'"), 'ENUM-Pflege entfällt.');
    foreach (['minimum_value', 'sector_codes_json', 'category_code', 'category_codes_json', 'service_type'] as $column) noopAssert(in_array($column, $columns, true), 'Spaltenpflege entfällt: '.$column);
    noopAssert((string)$pdo->query("SELECT service_type FROM offer_service_options WHERE id=1")->fetchColumn() === 'transit_time', 'Datenpflege service_type entfällt.');
    if (!$compareOnly) noopAssert($ddl <= 6, "Schemapflege läuft je Katalogaufruf ($ddl ALTER).");
    // Innerhalb einer Transaktion weiterhin keine DDL.
    $pdo->beginTransaction(); $before = $status();
    OfferServiceCatalogService::centralServices();
    noopAssert($pdo->inTransaction() && $delta($before)['Com_alter_table'] === 0, 'DDL in Transaktion.');
    $pdo->rollBack();
    echo "offer_read_path_noop_writes_mariadb_test: OK\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
