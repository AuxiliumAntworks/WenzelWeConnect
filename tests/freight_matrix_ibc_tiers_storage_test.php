<?php
declare(strict_types=1);
// Nutzerentscheidung 09.11.2026: tier load units are matched against the load-unit catalog,
// unknown units are „Sonderformat“; since 10.11.2026 a matrix load unit (form) always wins.
require __DIR__.'/freight_matrix_ibc_tiers_test.php';
use App\Services\FreightMatrixImportService;

function current_user_id(): int { return 1; }
$runtime = '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
ibcTierCheck(!is_link($runtime) && fileowner($runtime) === posix_geteuid(), 'Local instance ownership mismatch.');
ibcTierCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker missing.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid(posix_geteuid())['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
ibcTierCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Not the isolated synthetic database.');
$database = 'weconnect_ibc_tiers_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/008_freight_tariff_matrix.sql')) as $statement) {
        if (preg_match('/^CREATE TABLE IF NOT EXISTS freight_tariff_/i', ltrim($statement))) { $pdo->exec($statement); }
    }
    $pdo->exec('ALTER TABLE freight_tariff_sets ADD zone_model_id INT NULL, ADD pallet_type_code VARCHAR(30) NULL, ADD pallet_type_name VARCHAR(120) NULL, ADD loading_equipment_code VARCHAR(30) NULL, ADD loading_equipment_name VARCHAR(120) NULL');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3) NULL, ADD weight_to_kg DECIMAL(12,3) NULL, ADD info_text TEXT NULL');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD INDEX idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)');
    foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/220_freight_matrix_weight_tiers.sql')) as $statement) { $pdo->exec($statement); }
    $pdo->exec('ALTER TABLE freight_tariff_sets ADD COLUMN IF NOT EXISTS import_price_basis VARCHAR(2) NULL');
    $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
    $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY, name VARCHAR(120) NOT NULL, short_label VARCHAR(40) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1)');
    // Production catalog excerpt (read 09.11.2026): IBC without short label, CUSTOM = Sonderformat.
    $pdo->exec("INSERT INTO freight_pallet_types(code,name,short_label,is_active) VALUES('IBC','IBC Container','',1),('CUSTOM','Sonderformat','',1),('EUR_120X80','Europalette','EUP',1),('PAL','Palette','Pal.',1),('HP_80X60','Halbpalette','HP',1),('EW_90X64','Einwegpalette 90/64','',0)");
    $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY, country_code CHAR(2), name VARCHAR(180), sender_location_label VARCHAR(180), description TEXT, is_parcel_shipping INT DEFAULT 0, is_active INT, sort_order INT, created_by INT, updated_by INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY, zone_model_id INT, zone_number INT, zone_name VARCHAR(120), description TEXT, sort_order INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY, zone_id INT, plz_from VARCHAR(12), plz_to VARCHAR(12), label VARCHAR(120), sort_order INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE offer_freight_tariff_lines (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, block_instance_id INT UNSIGNED NULL, tariff_set_id INT UNSIGNED NULL, zone_id INT UNSIGNED NULL, price_row_id INT UNSIGNED NULL, pallet_count INT UNSIGNED NOT NULL DEFAULT 1, route_label VARCHAR(220) NULL, from_text VARCHAR(220) NULL, to_text VARCHAR(220) NULL, net_price DECIMAL(12,2) NOT NULL DEFAULT 0.00, quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000, net_total DECIMAL(12,2) NOT NULL DEFAULT 0.00, note TEXT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)');
    $sets = [1=>['IBC','IBC Container'], 2=>['EUR_120X80','Europalette'], 3=>[null,null], 4=>['CUSTOM','Sonderformat'], 5=>[null,null], 6=>['IBC','IBC Container']];
    $insertSet = $pdo->prepare("INSERT INTO freight_tariff_sets(id,name,country_code,pallet_type_code,pallet_type_name,loading_equipment_code,loading_equipment_name,created_at,updated_at) VALUES(:id,:name,'AT',:code,:unit_name,:le_code,:le_name,NOW(),NOW())");
    foreach ($sets as $id => [$code, $name]) { $insertSet->execute([':id'=>$id, ':name'=>'Synthetic '.$id, ':code'=>$code, ':unit_name'=>$name, ':le_code'=>$code, ':le_name'=>$name]); }
    $service = new FreightMatrixImportService();
    $state = static function() use ($pdo): array { $out = []; foreach (['freight_tariff_sets','freight_tariff_zones','freight_tariff_zone_plz_ranges','freight_tariff_price_rows','freight_tariff_prices','freight_zone_models','freight_zone_model_zones','freight_zone_model_plz_ranges','offer_freight_tariff_lines'] as $t) { $out[$t] = $pdo->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll(); } return $out; };
    $rows = static function(int $set) use ($pdo): array { return $pdo->query('SELECT r.pallet_count,r.row_label,r.info_text,z.zone_number,z.zone_name,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id WHERE p.tariff_set_id='.$set.' ORDER BY r.sort_order,z.zone_number')->fetchAll(); };
    $unit = static fn(int $set): array => $pdo->query('SELECT pallet_type_code,pallet_type_name,loading_equipment_code,loading_equipment_name,import_price_basis FROM freight_tariff_sets WHERE id='.$set)->fetch();
    $labels = static fn(int $set): array => array_values(array_unique(array_column($rows($set), 'row_label')));
    $input = ibcTierInput();
    $regions = [1=>'Untersteiermark',2=>'Obersteiermark',3=>'Oberösterreich',4=>'Wien, Niederösterreich',5=>'Rest Österreich'];

    // 1) Matrix with IBC: exact user matrix, unchanged unit prices, quantities and labels.
    $first = $service->import($pdo, 1, $input, true, true, 'AT 8141 Synthetic', 'FP');
    ibcTierCheck($first['rows'] === 4 && $first['zones'] === 5 && $first['prices'] === 20, 'Dimensions differ.');
    $stored = $rows(1);
    foreach ($stored as $i => $cell) {
        $tier = intdiv($i, 5); $zone = $i % 5 + 1;
        ibcTierCheck((int)$cell['pallet_count'] === [1,3,5,6][$tier] && $cell['row_label'] === ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'][$tier], 'Quantity/label differs in row '.$tier.'.');
        ibcTierCheck((float)$cell['net_price'] === ibcTierPrices()[$tier][$zone - 1] && $cell['zone_name'] === $regions[$zone], 'Price/zone differs.');
    }
    ibcTierCheck($unit(1) === ['pallet_type_code'=>'IBC','pallet_type_name'=>'IBC Container','loading_equipment_code'=>'IBC','loading_equipment_name'=>'IBC Container','import_price_basis'=>'FP'], 'Matrix load unit or basis changed.');
    ibcTierCheck((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_zone_plz_ranges')->fetchColumn() === 0, 'Text zone got PLZ.');
    foreach ([true, false] as $replace) { $service->import($pdo, 1, $input, $replace, true, 'AT 8141 Synthetic', 'FP'); ibcTierCheck($rows(1) === $stored, 'Repeated import changed content.'); }

    // 2) Offer copy keeps the tier labels and unit prices per load unit.
    ibcTierCheck(App\Services\OfferFreightMatrixService::materialize($pdo, 77, 1, 0, 1, true) === 20, 'Offer copy incomplete.');
    $offer = $pdo->query('SELECT DISTINCT from_text, pallet_count FROM offer_freight_tariff_lines WHERE offer_id=77 ORDER BY sort_order')->fetchAll();
    ibcTierCheck(array_column($offer, 'from_text') === ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'] && array_map('intval', array_column($offer, 'pallet_count')) === [1,3,5,6], 'Offer labels differ.');
    ibcTierCheck((float)$pdo->query("SELECT net_price FROM offer_freight_tariff_lines WHERE offer_id=77 AND from_text='bis 3 IBC' ORDER BY sort_order LIMIT 1")->fetchColumn() === 35.5, 'Offer unit price changed.');

    // 3) Nutzerentscheidung 10.11.2026: das Lademittel kommt aus dem Formular (Matrix).
    //    Eine abweichende Einheit in der Tabelle wird ignoriert; die Zeilen erhalten das
    //    Lademittel der Matrix. Geprüft in einer zurückgerollten Transaktion.
    foreach ([[2, $input, ['1 EUP','bis 3 EUP','bis 5 EUP','ab 6 EUP'], 'EUR_120X80'],
              [1, str_replace('IBC', 'Kanister', $input), ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'], 'IBC'],
              [1, str_replace('IBC', 'Halbpalette', $input), ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'], 'IBC'],
              [1, str_replace('IBC', 'FP', $input), ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'], 'IBC'],
              [1, str_replace(['bis 3 IBC', 'IBC'], ['3 FP', 'FP'], $input), ['1 IBC','3 IBC','bis 5 IBC','ab 6 IBC'], 'IBC'],
             ] as [$set, $variant, $expectedLabels, $expectedCode]) {
        $before = $state();
        $pdo->beginTransaction();
        try {
            $service->import($pdo, $set, $variant, true, true, 'AT 8141 Synthetic', 'FP');
            ibcTierCheck($labels($set) === $expectedLabels, 'Matrix load unit not used: '.implode(', ', $labels($set)));
            ibcTierCheck($unit($set)['pallet_type_code'] === $expectedCode, 'Matrix load unit changed.');
        } finally { $pdo->rollBack(); }
        ibcTierCheck($state() === $before, 'Rollback incomplete.');
    }

    // 4) A matrix without a load unit takes over the recognised unit or „Sonderformat“.
    $service->import($pdo, 3, $input, true, true, 'AT 8141 Synthetic', 'FP');
    ibcTierCheck(array_slice($unit(3), 0, 4) === ['pallet_type_code'=>'IBC','pallet_type_name'=>'IBC Container','loading_equipment_code'=>'IBC','loading_equipment_name'=>'IBC Container'] && $labels(3) === ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'], 'Empty matrix not assigned IBC.');
    $service->import($pdo, 5, str_replace('IBC', 'Kanister', $input), true, true, 'AT 8141 Synthetic', 'FP');
    ibcTierCheck(array_slice($unit(5), 0, 4) === ['pallet_type_code'=>'CUSTOM','pallet_type_name'=>'Sonderformat','loading_equipment_code'=>'CUSTOM','loading_equipment_name'=>'Sonderformat'] && $labels(5) === ['1 Kanister','bis 3 Kanister','bis 5 Kanister','ab 6 Kanister'], 'Unknown unit not Sonderformat.');
    // A Sonderformat matrix accepts unknown units; catalog lookups ignore case.
    $service->import($pdo, 4, str_replace('IBC', 'Kanister', $input), true, true, 'AT 8141 Synthetic', 'FP');
    ibcTierCheck($labels(4) === ['1 Kanister','bis 3 Kanister','bis 5 Kanister','ab 6 Kanister'] && $unit(4)['pallet_type_code'] === 'CUSTOM', 'Sonderformat matrix.');
    $service->import($pdo, 4, str_replace('IBC', 'sonderformat', $input), true, true, 'AT 8141 Synthetic', 'FP');
    ibcTierCheck($labels(4) === ['1 sonderformat','bis 3 sonderformat','bis 5 sonderformat','ab 6 sonderformat'], 'Catalog name match for Sonderformat.');

    // 5) Rows without a unit use the matrix load unit.
    $service->import($pdo, 6, str_replace(' IBC', '', $input), true, true, 'AT 8141 Synthetic', 'FP');
    ibcTierCheck($labels(6) === ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'] && $unit(6)['pallet_type_code'] === 'IBC', 'Unitless rows.');
    $service->import($pdo, 6, str_replace('IBC', 'ibc container', $input), true, true, 'AT 8141 Synthetic', 'FP');
    ibcTierCheck($labels(6) === ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'], 'Name match.');

    // 6) Sendungspreise keep the established up-to semantics for any load unit.
    $vpInput = str_replace("ab 6 IBC\t€ 26,62\t€ 49,71\t€ 61,51\t€ 52,28\t€ 80,55\n", '', $input);
    $service->import($pdo, 6, $vpInput, true, true, 'AT 8141 Synthetic', 'VP');
    ibcTierCheck($labels(6) === ['1 IBC','bis 3 IBC','bis 5 IBC'] && $unit(6)['import_price_basis'] === 'VP' && (float)$rows(6)[5]['net_price'] === 35.5 && $rows(6)[5]['info_text'] === 'Pauschalpreis bis zur angegebenen Menge', 'VP tiers.');

    // 6b) Nutzerentscheidung 10.11.2026: „x Lademittel“ mit Sendungspreis wird unverändert gespeichert (keine Multiplikation).
    $before = $state();
    $pdo->beginTransaction();
    try {
        $service->import($pdo, 6, str_replace('bis 3 IBC', '3 IBC', $vpInput), true, true, 'AT 8141 Synthetic', 'VP');
        $exactRow = array_values(array_filter($rows(6), static fn(array $row): bool => $row['row_label'] === '3 IBC'));
        ibcTierCheck($labels(6) === ['1 IBC','3 IBC','bis 5 IBC'] && count($exactRow) === 5 && (float)$exactRow[0]['net_price'] === 35.5 && (int)$exactRow[0]['pallet_count'] === 3 && (string)$exactRow[0]['info_text'] === '', 'VP exact quantity stored.');
    } finally { $pdo->rollBack(); }
    ibcTierCheck($state() === $before, 'Rollback incomplete (VP exact).');

    // 7) A late database failure rolls back the unit assignment together with prices.
    $pdo->exec('UPDATE freight_tariff_sets SET pallet_type_code=NULL,pallet_type_name=NULL,loading_equipment_code=NULL,loading_equipment_name=NULL WHERE id=3');
    $pdo->exec("CREATE TRIGGER fail_ibc_price BEFORE INSERT ON freight_tariff_prices FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");
    $before = $state();
    try { $service->import($pdo, 3, str_replace('IBC', 'Kanister', $input), true, true, 'AT 8141 Synthetic', 'FP'); throw new LogicException('DB failure missing.'); }
    catch (PDOException) { ibcTierCheck($state() === $before, 'Late failure left partial changes.'); }
    $pdo->exec('DROP TRIGGER fail_ibc_price');
    echo "IBC tier storage: 20 unit prices/labels/quantities, offer copy, 5 table units ignored in favour of the matrix load unit, IBC/Sonderformat assignment, unitless rows, VP and atomic failure passed\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, null);
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
