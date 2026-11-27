<?php
declare(strict_types=1);
// Nutzerauftrag 23.11.2026 (_manual/frachtmatrix-angebotsgebunden.md): Frachtmatrix gehört genau einem Angebotsbaustein.
// Prüft Migration 538 (Schema), Eigentum, eigene Kopie bei Kopierwegen samt Verweis-Umstellung, Schreibschutz fremder
// Matrizen und PLZ aus dem Import – auf der isolierten MariaDB mit AuditedPDO, nativen Prepares und Produktiv-sql_mode.
spl_autoload_register(static function (string $class): void { if (str_starts_with($class, 'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; });
if (!function_exists('current_user_id')) { function current_user_id(): ?int { return 7; } }
use App\Services\FreightMatrixOwnership;
$checks = 0;
function check(bool $ok, string $message): void { global $checks; $checks++; if (!$ok) throw new RuntimeException('FAIL: '.$message); }
$runtime = '/private/tmp/weconnect-mariadb-'.posix_geteuid();
check(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Isolated instance marker');
$pdo = new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid(posix_geteuid())['name'], '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$db = 'freight_owner_test_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE '.$db); $pdo->exec('USE '.$db);
$pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
try {
    App\Core\Audit::ensureChangeLogStorage($pdo);
    $pdo->exec('CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY, tenant_id INT UNSIGNED NULL)');
    $pdo->exec('CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, data_json LONGTEXT NULL, updated_at DATETIME NULL)');
    $pdo->exec("CREATE TABLE freight_tariff_sets (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(180) NOT NULL, description TEXT NULL, tariff_basis ENUM('PAL','LDM','KG','custom') NOT NULL DEFAULT 'PAL', country_code CHAR(2) NOT NULL DEFAULT 'AT', zone_model_id INT UNSIGNED NULL, matrix_key VARCHAR(220) NULL, currency CHAR(3) NOT NULL DEFAULT 'EUR', is_default TINYINT(1) NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)");
    $pdo->exec('CREATE TABLE freight_tariff_zones (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tariff_set_id INT UNSIGNED NOT NULL, zone_number INT UNSIGNED NOT NULL, zone_name VARCHAR(120) NOT NULL, description TEXT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY uq_tariff_zone (tariff_set_id, zone_number))');
    $pdo->exec("CREATE TABLE freight_tariff_zone_plz_ranges (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, zone_id INT UNSIGNED NOT NULL, country_code CHAR(2) NOT NULL DEFAULT 'AT', plz_from VARCHAR(12) NOT NULL, plz_to VARCHAR(12) NOT NULL, label VARCHAR(120) NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)");
    $pdo->exec('CREATE TABLE freight_tariff_price_rows (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tariff_set_id INT UNSIGNED NOT NULL, pallet_count INT UNSIGNED NOT NULL, row_label VARCHAR(120) NOT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, hint_text VARCHAR(500) NULL)');
    $pdo->exec("CREATE TABLE freight_tariff_prices (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tariff_set_id INT UNSIGNED NOT NULL, price_row_id INT UNSIGNED NOT NULL, zone_id INT UNSIGNED NOT NULL, net_price DECIMAL(12,2) NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL DEFAULT 'EUR', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY uq_tariff_price (price_row_id, zone_id))");
    $pdo->exec('CREATE TABLE offer_freight_tariff_lines (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, block_instance_id INT UNSIGNED NULL, tariff_set_id INT UNSIGNED NULL, zone_id INT UNSIGNED NULL, price_row_id INT UNSIGNED NULL, net_price DECIMAL(12,2) NOT NULL DEFAULT 0)');
    $pdo->exec('CREATE TABLE offer_freight_matrices (id INT AUTO_INCREMENT PRIMARY KEY, offer_id INT NOT NULL, block_instance_id INT NULL, source_tariff_set_id INT NULL)');
    $pdo->exec('CREATE TABLE offer_freight_matrix_rows (id INT AUTO_INCREMENT PRIMARY KEY, offer_matrix_id INT NOT NULL, source_price_row_id INT NULL, row_label VARCHAR(255) NOT NULL)');
    $pdo->exec('CREATE TABLE offer_freight_matrix_cells (id INT AUTO_INCREMENT PRIMARY KEY, offer_matrix_id INT NOT NULL, offer_matrix_row_id INT NOT NULL, source_zone_id INT NULL, zone_no INT NOT NULL, price DECIMAL(12,2) NOT NULL DEFAULT 0)');
    $pdo->exec('CREATE TABLE offer_freight_price_adjustments (id INT AUTO_INCREMENT PRIMARY KEY, offer_id INT NOT NULL, block_instance_id INT NULL, tariff_set_id INT NULL)');
    $pdo->exec('CREATE TABLE tenant_offer_resources (resource_kind VARCHAR(40) NOT NULL, resource_id BIGINT UNSIGNED NOT NULL, owner_tenant_id INT UNSIGNED NOT NULL, PRIMARY KEY (resource_kind, resource_id))');

    check(!FreightMatrixOwnership::ready($pdo), 'Before migration 538 the ownership columns are absent');
    FreightMatrixOwnership::assign($pdo, 1, 1, 10); // ohne Spalten: keine Wirkung, kein Fehler
    foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', (string)file_get_contents(dirname(__DIR__).'/_database/migrations/538_freight_matrix_offer_owned_schema.sql'))))) as $sql) { $pdo->exec($sql); }
    foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', (string)file_get_contents(dirname(__DIR__).'/_database/migrations/538_freight_matrix_offer_owned_schema.sql'))))) as $sql) { $pdo->exec($sql); }
    App\Core\DatabaseSchema::forget($pdo);
    check(FreightMatrixOwnership::ready($pdo), 'Migration 538 is repeatable and adds the ownership columns');

    // Ausgangslage: Angebot 1 (Mandant 1), Baustein 10 mit eigener Matrix; Angebot 2 (Mandant 1) als Kopie mit Baustein 20.
    $pdo->exec('INSERT INTO offers VALUES (1, 1), (2, 1), (3, NULL)');
    $pdo->exec("INSERT INTO freight_tariff_sets (id, name, matrix_key, created_at, updated_at) VALUES (100, 'AT Matrix', 'offer_import_x', NOW(), NOW()), (200, 'Altbestand', 'catalog', NOW(), NOW())");
    FreightMatrixOwnership::assign($pdo, 100, 1, 10);
    FreightMatrixOwnership::storeZoneInfo($pdo, 100, 'AT_GRAZ_8000_2 Zonen', 'AT 8000 Graz', true);
    $pdo->exec("INSERT INTO freight_tariff_zones (id, tariff_set_id, zone_number, zone_name, created_at, updated_at) VALUES (11, 100, 1, 'Zone 1', NOW(), NOW()), (12, 100, 2, 'Zone 2', NOW(), NOW())");
    $pdo->exec("INSERT INTO freight_tariff_zone_plz_ranges (zone_id, plz_from, plz_to, label, created_at, updated_at) VALUES (11, '80', '85', '80-85', NOW(), NOW()), (12, '10', '15', NULL, NOW(), NOW())");
    $pdo->exec("INSERT INTO freight_tariff_price_rows (id, tariff_set_id, pallet_count, row_label, sort_order, hint_text, created_at, updated_at) VALUES (21, 100, 1, '1 PAL', 10, 'Hinweis', NOW(), NOW()), (22, 100, 2, '2 PAL', 20, NULL, NOW(), NOW())");
    $pdo->exec('INSERT INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, created_at, updated_at) VALUES (100,21,11,10.50,NOW(),NOW()),(100,21,12,11.50,NOW(),NOW()),(100,22,11,20.00,NOW(),NOW()),(100,22,12,21.00,NOW(),NOW())');
    $pdo->exec("INSERT INTO tenant_offer_resources VALUES ('tariff', 100, 1)");
    $pdo->exec("INSERT INTO offer_block_instances VALUES (10, 1, '{\"title\":\"Fracht – Ä\",\"freight_tariff_set_id\":100}', NOW()), (20, 2, '{\"title\":\"Fracht – Ä\",\"freight_tariff_set_id\":100}', NOW()), (30, 3, '{\"freight_tariff_set_id\":200}', NOW())");
    foreach ([[1, 10], [2, 20]] as [$offer, $block]) {
        $pdo->exec("INSERT INTO offer_freight_tariff_lines (offer_id, block_instance_id, tariff_set_id, zone_id, price_row_id, net_price) VALUES ($offer,$block,100,11,21,10.50),($offer,$block,100,12,21,11.50),($offer,$block,100,11,22,20.00),($offer,$block,100,12,22,21.00),($offer,$block,100,NULL,NULL,5.00)");
        $pdo->exec("INSERT INTO offer_freight_matrices (offer_id, block_instance_id, source_tariff_set_id) VALUES ($offer,$block,100)");
        $m = (int)$pdo->lastInsertIdForTable('offer_freight_matrices');
        $pdo->exec("INSERT INTO offer_freight_matrix_rows (offer_matrix_id, source_price_row_id, row_label) VALUES ($m,21,'1 PAL'),($m,22,'2 PAL')");
        $r = (int)$pdo->lastInsertIdForTable('offer_freight_matrix_rows');
        $pdo->exec("INSERT INTO offer_freight_matrix_cells (offer_matrix_id, offer_matrix_row_id, source_zone_id, zone_no, price) VALUES ($m,$r,11,1,10.50),($m,$r,12,2,11.50)");
        $pdo->exec("INSERT INTO offer_freight_price_adjustments (offer_id, block_instance_id, tariff_set_id) VALUES ($offer,$block,100)");
    }

    // Schreibschutz: eigene Matrix ja, fremde nein, Altbestand ohne Eigentum unverändert bearbeitbar.
    FreightMatrixOwnership::assertEditable($pdo, 100, 1, 10);
    FreightMatrixOwnership::assertEditable($pdo, 200, 3, 30);
    $refused = false; try { FreightMatrixOwnership::assertEditable($pdo, 100, 2, 20); } catch (RuntimeException) { $refused = true; }
    check($refused, 'A matrix owned by another offer cannot be edited');
    $refused = false; try { FreightMatrixOwnership::assertEditable($pdo, 100, 1, 11); } catch (RuntimeException) { $refused = true; }
    check($refused, 'A matrix owned by another block of the same offer cannot be edited');

    // Kopierweg: Angebot 2 erhält eine eigene Kopie, alle Verweise des Bausteins 20 werden umgestellt.
    $pdo->beginTransaction();
    FreightMatrixOwnership::detachCopiedOffer($pdo, 2, [20], 7);
    $pdo->commit();
    $data20 = json_decode((string)$pdo->query('SELECT data_json FROM offer_block_instances WHERE id=20')->fetchColumn(), true);
    $new = (int)$data20['freight_tariff_set_id'];
    check($new > 0 && $new !== 100, 'Copied block references its own matrix');
    check($data20['title'] === 'Fracht – Ä', 'Other block values are kept (UTF-8)');
    $set = $pdo->query('SELECT * FROM freight_tariff_sets WHERE id='.$new)->fetch();
    check((int)$set['owner_offer_id'] === 2 && (int)$set['owner_block_instance_id'] === 20, 'Copy is owned by the target block');
    check($set['zone_model_name'] === 'AT_GRAZ_8000_2 Zonen' && $set['zone_model_sender_location'] === 'AT 8000 Graz' && (int)$set['is_parcel_shipping'] === 1, 'Zone model data is copied');
    check(str_starts_with((string)$set['matrix_key'], 'offer_import_'), 'Copy is no shared catalog matrix');
    check((int)$pdo->query("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='tariff' AND resource_id=".$new)->fetchColumn() === 1, 'Copy belongs to the tenant of the target offer');
    $count = static fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();
    check($count("SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=$new") === 2, 'Zones copied');
    check($count("SELECT COUNT(*) FROM freight_tariff_zone_plz_ranges r JOIN freight_tariff_zones z ON z.id=r.zone_id WHERE z.tariff_set_id=$new") === 2, 'PLZ copied');
    check($count("SELECT COUNT(*) FROM freight_tariff_price_rows WHERE tariff_set_id=$new AND hint_text='Hinweis'") === 1, 'Rows with hints copied');
    check($count("SELECT SUM(net_price*100) FROM freight_tariff_prices WHERE tariff_set_id=$new") === 6300, 'Prices copied unchanged');
    check($count("SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=2 AND tariff_set_id=$new") === 5, 'All copied lines moved to the own matrix');
    check($count("SELECT COUNT(*) FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id AND z.tariff_set_id=l.tariff_set_id LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id AND r.tariff_set_id=l.tariff_set_id WHERE l.offer_id=2 AND l.zone_id IS NOT NULL AND (z.id IS NULL OR r.id IS NULL)") === 0, 'Line rows and zones belong to the own matrix');
    check($count('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=2 AND zone_id IS NULL AND price_row_id IS NULL') === 1, 'Empty references stay empty');
    check($count("SELECT COUNT(*) FROM offer_freight_matrices WHERE offer_id=2 AND source_tariff_set_id=$new") === 1, 'Snapshot points to the own matrix');
    check($count("SELECT COUNT(*) FROM offer_freight_matrix_rows r JOIN offer_freight_matrices m ON m.id=r.offer_matrix_id JOIN freight_tariff_price_rows p ON p.id=r.source_price_row_id AND p.tariff_set_id=$new WHERE m.offer_id=2") === 2, 'Snapshot rows mapped');
    check($count("SELECT COUNT(*) FROM offer_freight_matrix_cells c JOIN offer_freight_matrices m ON m.id=c.offer_matrix_id JOIN freight_tariff_zones z ON z.id=c.source_zone_id AND z.tariff_set_id=$new WHERE m.offer_id=2") === 2, 'Snapshot cells mapped');
    check($count("SELECT COUNT(*) FROM offer_freight_price_adjustments WHERE offer_id=2 AND tariff_set_id=$new") === 1, 'Zone adjustments mapped');
    check($count('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=1 AND tariff_set_id=100') === 5 && $count('SELECT COUNT(*) FROM offer_freight_matrices WHERE offer_id=1 AND source_tariff_set_id=100') === 1, 'Source offer unchanged');
    check($count('SELECT SUM(net_price*100) FROM freight_tariff_prices WHERE tariff_set_id=100') === 6300, 'Source matrix unchanged');
    check(FreightMatrixOwnership::detachCopiedBlock($pdo, 2, 20, 7) === 0, 'Repeated detach changes nothing');
    check(FreightMatrixOwnership::detachCopiedBlock($pdo, 1, 10, 7) === 0, 'Owner block is not detached');

    // Altbestand (ohne Eigentum) wird bei einem Kopierweg ebenfalls abgelöst; Mandant aus der Quelle, wenn das Angebot keinen hat.
    $pdo->exec("INSERT INTO tenant_offer_resources VALUES ('tariff', 200, 1)");
    $pdo->beginTransaction(); $legacyCopy = FreightMatrixOwnership::detachCopiedBlock($pdo, 3, 30, 7); $pdo->commit();
    check($legacyCopy > 0 && (int)$pdo->query("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='tariff' AND resource_id=".$legacyCopy)->fetchColumn() === 1, 'Legacy matrix detached, tenant from source');

    // Import: PLZ direkt in die Matrixzone, Länge wie Spalte.
    FreightMatrixOwnership::replaceZoneRanges($pdo, 11, 'AT', [['from' => '8010', 'to' => '8020', 'label' => ''], ['from' => '', 'to' => '1'], ['from' => '1234567890123', 'to' => '', 'label' => str_repeat('x', 130)]]);
    $ranges = $pdo->query('SELECT plz_from, plz_to, label FROM freight_tariff_zone_plz_ranges WHERE zone_id=11 ORDER BY sort_order')->fetchAll();
    check(count($ranges) === 2 && $ranges[0]['plz_from'] === '8010' && $ranges[0]['label'] === null && strlen($ranges[1]['plz_from']) === 12 && $ranges[1]['plz_to'] === $ranges[1]['plz_from'] && mb_strlen((string)$ranges[1]['label']) === 120, 'Import ranges replace the zone ranges');
    $info = FreightMatrixOwnership::zoneInfo($pdo, 100);
    check($info['owned'] && $info['is_parcel_shipping'], 'Zone info of an owned matrix');
    check(!FreightMatrixOwnership::zoneInfo($pdo, 200)['owned'], 'Legacy matrix is not owned');
    check(str_contains(FreightMatrixOwnership::zoneSelect($pdo), 'COALESCE(zm.name, s.zone_model_name)'), 'Zone select uses the copied name as fallback');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    $pdo->exec('DROP DATABASE '.$db);
}
echo "OK freight_matrix_ownership_mariadb_test ($checks checks)\n";
