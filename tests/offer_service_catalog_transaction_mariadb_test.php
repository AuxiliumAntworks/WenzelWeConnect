<?php
declare(strict_types=1);
/**
 * Fehlerkorrektur 12.11.2026: Das Lesen des Leistungskatalogs (Katalogkopie beim Einfügen von Laufzeiten/Zusatzleistungen)
 * darf eine laufende Transaktion nicht durch Laufzeit-DDL implizit beenden. Vorher: „Baustein einfügen“ meldete einen
 * Fehler, der Baustein war durch das implizite COMMIT aber trotzdem gespeichert (Angebot 826, 12.11.2026).
 * Läuft ausschließlich gegen die isolierte lokale MariaDB (tools/local-test/mariadb.sh start).
 */
require dirname(__DIR__).'/vendor/autoload.php';
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Services\OfferServiceCatalogService;
use App\Services\OfferServiceCatalogSnapshot;

function txAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
txAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid
    && trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Isolierte Datenbank erforderlich.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$server = $pdo->query('SELECT @@datadir d, @@skip_networking n')->fetch();
txAssert(realpath($server['d']) === realpath($runtime.'/data') && (int)$server['n'] === 1, 'Keine Produktivdatenbank.');
$db = 'weconnect_catalogtx_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
(new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("CREATE TABLE offer_service_categories (code VARCHAR(80) NOT NULL PRIMARY KEY, name VARCHAR(160) NOT NULL, description TEXT NULL,
        sort_order INT NOT NULL DEFAULT 100, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NULL, updated_at DATETIME NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offer_service_categories(code,name,sort_order) VALUES('piece_goods','Stückgut',10),('ltl','Teilladung',20),('ftl','Komplettladung',30),('warehouse','Lager',40)");
    $pdo->exec("CREATE TABLE offer_service_options (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, description TEXT NULL,
        transit_time VARCHAR(190) NULL, service_type VARCHAR(32) NOT NULL DEFAULT 'additional_service', category_code VARCHAR(80) NULL,
        category_codes_json TEXT NULL, price_mode ENUM('absolute','percent') NOT NULL DEFAULT 'absolute', price_value DECIMAL(12,2) NULL,
        minimum_value DECIMAL(12,2) NULL, countries_json TEXT NULL, sector_codes_json TEXT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 100) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offer_service_options(title,transit_time,service_type,category_code,category_codes_json) VALUES('24h Österreich','24 Stunden','transit_time','piece_goods','[\"piece_goods\"]')");
    $pdo->exec('CREATE TABLE probe (id INT PRIMARY KEY) ENGINE=InnoDB');
    DatabaseSchema::forget($pdo);
    $enumBefore = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_service_options' AND COLUMN_NAME='price_mode'")->fetchColumn();

    // 1) Katalogkopie innerhalb einer Transaktion (wie OfferServiceGroupService::loadBlock → OfferBlockInstanceService::create).
    $pdo->beginTransaction();
    $pdo->exec('INSERT INTO probe VALUES (1)');
    $data = OfferServiceCatalogSnapshot::withSnapshot(['block_code' => 'surcharge.transit_time'], []);
    txAssert($pdo->inTransaction(), 'Katalogkopie beendet die laufende Transaktion.');
    $pdo->rollBack();
    txAssert((int)$pdo->query('SELECT COUNT(*) FROM probe')->fetchColumn() === 0, 'Implizites COMMIT: Rollback greift nicht mehr.');
    $snapshot = OfferServiceCatalogSnapshot::fromData($data);
    txAssert($snapshot !== null && count($snapshot['services']) === 1 && $snapshot['services'][0]['title'] === '24h Österreich', 'Katalogkopie innerhalb der Transaktion unvollständig.');
    $enumInTx = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_service_options' AND COLUMN_NAME='price_mode'")->fetchColumn();
    txAssert($enumInTx === $enumBefore, 'In der Transaktion wurde DDL ausgeführt.');

    // 2) Direkter Katalogaufruf in Transaktion ebenfalls ohne DDL.
    $pdo->beginTransaction();
    $pdo->exec('INSERT INTO probe VALUES (2)');
    OfferServiceCatalogService::centralServices(false);
    OfferServiceCatalogService::schemaEnsure();
    OfferServiceCatalogService::categoriesSchemaEnsure();
    txAssert($pdo->inTransaction(), 'Katalogaufruf beendet die laufende Transaktion.');
    $pdo->rollBack();
    txAssert((int)$pdo->query('SELECT COUNT(*) FROM probe')->fetchColumn() === 0, 'Katalogaufruf committet implizit.');

    // 3) Ohne Transaktion bleibt das bisherige Verhalten (Bestandspflege des ENUM) unverändert.
    OfferServiceCatalogService::schemaEnsure();
    $enumAfter = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_service_options' AND COLUMN_NAME='price_mode'")->fetchColumn();
    txAssert(str_contains($enumAfter, "'per_package'"), 'Bisherige Schemapflege außerhalb von Transaktionen entfällt.');
    echo "offer_service_catalog_transaction_mariadb_test: OK\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
