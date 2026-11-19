<?php
declare(strict_types=1);

// Nutzerentscheidungen 12.11.2026: Migration 502 (angebotseigener Matrix-Hinweis) und Schreibweg gegen die
// isolierte MariaDB mit nativen Prepares wie produktiv. Tabellen nach Produktivschema vom 12.11.2026
// (ohne Fremdschlüssel auf nicht benötigte Tabellen). Nutzt nur den Socket aus tools/local-test/mariadb.sh,
// legt eine Zufallsdatenbank an und löscht sie wieder.
require dirname(__DIR__).'/app/bootstrap.php';

use App\Core\DatabaseSchema;
use App\Services\OfferFreightRowHint as OfferHint;

$socket = getenv('WECONNECT_TEST_MARIADB_SOCKET') ?: '/private/tmp/weconnect-mariadb-'.posix_getuid().'/mysql.sock';
if (!file_exists($socket)) { fwrite(STDERR, "MariaDB-Testinstanz fehlt: $socket\n"); exit(1); }
$pdo = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', get_current_user(), '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$db = 'wc_rowhint_'.bin2hex(random_bytes(4));
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) { $failures++; fwrite(STDERR, "FAIL: $label\n"); } };
try {
    $pdo->exec("USE `$db`");
    $pdo->exec("CREATE TABLE freight_tariff_price_rows (id int(10) unsigned NOT NULL AUTO_INCREMENT, tariff_set_id int(10) unsigned NOT NULL, pallet_count int(10) unsigned NOT NULL,
        weight_from_kg decimal(12,3) DEFAULT NULL, weight_to_kg decimal(12,3) DEFAULT NULL, row_label varchar(120) NOT NULL, info_text varchar(500) DEFAULT NULL,
        sort_order int(10) unsigned NOT NULL DEFAULT 100, created_at datetime NOT NULL, updated_at datetime NOT NULL, hint_text varchar(500) DEFAULT NULL, PRIMARY KEY (id),
        KEY idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE offer_freight_tariff_lines (id int(10) unsigned NOT NULL AUTO_INCREMENT, offer_id int(10) unsigned NOT NULL, block_instance_id int(10) unsigned DEFAULT NULL,
        tariff_set_id int(10) unsigned DEFAULT NULL, zone_id int(10) unsigned DEFAULT NULL, price_row_id int(10) unsigned DEFAULT NULL, pallet_count int(10) unsigned NOT NULL DEFAULT 1,
        route_label varchar(220) DEFAULT NULL, from_text varchar(220) DEFAULT NULL, to_text varchar(220) DEFAULT NULL, net_price decimal(12,2) NOT NULL DEFAULT 0.00,
        quantity decimal(12,3) NOT NULL DEFAULT 1.000, net_total decimal(12,2) NOT NULL DEFAULT 0.00, note text DEFAULT NULL, sort_order int(10) unsigned NOT NULL DEFAULT 100,
        created_by int(10) unsigned DEFAULT NULL, updated_by int(10) unsigned DEFAULT NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id),
        KEY idx_offer_freight_tariff_lines_offer (offer_id), KEY idx_offer_freight_tariff_lines_block (block_instance_id), KEY fk_offer_freight_lines_row (price_row_id),
        CONSTRAINT fk_offer_freight_lines_row FOREIGN KEY (price_row_id) REFERENCES freight_tariff_price_rows (id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE offer_freight_matrix_rows (id int unsigned AUTO_INCREMENT PRIMARY KEY, offer_matrix_id int unsigned NOT NULL, source_price_row_id int unsigned NULL,
        row_label varchar(220) NULL, hint_text varchar(500) DEFAULT NULL)");
    $pdo->exec("INSERT INTO freight_tariff_price_rows (id,tariff_set_id,pallet_count,row_label,sort_order,created_at,updated_at,hint_text) VALUES
        (701,50,1,'bis 100 kg',10,'2026-01-01','2026-01-01',NULL),(702,50,2,'bis 200 kg',20,'2026-01-01','2026-01-01','Stamm'),
        (721,52,1,'bis 100 kg',10,'2026-01-01','2026-01-01',NULL),(722,52,2,'bis 300 kg',20,'2026-01-01','2026-01-01',NULL)");
    $lines = $pdo->prepare("INSERT INTO offer_freight_tariff_lines (offer_id,block_instance_id,tariff_set_id,zone_id,price_row_id,net_price,created_at,updated_at) VALUES (?,?,?,?,?,10,'2026-01-01 00:00:00','2026-01-01 00:00:00')");
    foreach ([[686,9489,50],[700,9600,50]] as [$offer, $block, $set]) {
        foreach ([701, 702] as $row) { foreach ([801, 802] as $zone) { $lines->execute([$offer, $block, $set, $zone, $row]); } }
    }
    $state = static fn(): array => $pdo->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
    $before = $state();

    // Migration 502: additive, existing rows unchanged, repeatable.
    $sql = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/'.OfferHint::MIGRATION);
    $pdo->exec($sql);
    $pdo->exec($sql);
    DatabaseSchema::forget($pdo);
    $after = $state();
    $check(array_map(static fn(array $r): array => array_diff_key($r, ['hint_text'=>1]), $after) === $before, 'existing rows unchanged');
    $check(array_unique(array_column($after, 'hint_text')) === [null], 'new column NULL');
    $check(OfferHint::ready($pdo), 'feature detected after 491 + 502');

    // Save with native prepares: only offer 686 / block 9489, every zone line of the row.
    $written = OfferHint::save($pdo, 686, 9489, 50, ['701'=>'1/4 LKW', '702'=>'Stamm'], 5);
    $check($written === 2, 'two rows written (new hint + shown master hint)');
    $check((int)$pdo->query("SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=686 AND price_row_id=701 AND hint_text='1/4 LKW' AND updated_by=5")->fetchColumn() === 2, 'hint on both zone lines');
    $check((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=700 AND hint_text IS NOT NULL')->fetchColumn() === 0, 'other offer untouched');
    $check($pdo->query('SELECT hint_text FROM freight_tariff_price_rows WHERE id=701')->fetchColumn() === null, 'master untouched');
    $check(OfferHint::save($pdo, 686, 9489, 50, ['701'=>'1/4 LKW', '702'=>'Stamm'], 5) === 0, 'unchanged save writes nothing');
    try { OfferHint::save($pdo, 686, 9489, 50, ['701'=>'<x>'], 5); $check(false, 'markup rejected'); } catch (DomainException) { }

    // Re-import carry-over by row label (new set 52), import without own hints.
    $remembered = OfferHint::rememberForImport($pdo, 686, 9489);
    $pdo->exec('DELETE FROM offer_freight_tariff_lines WHERE offer_id=686 AND block_instance_id=9489');
    foreach ([721, 722] as $row) { $lines->execute([686, 9489, 52, 821, $row]); }
    $check(OfferHint::applyAfterImport($pdo, 686, 9489, 52, $remembered, ['rows'=>[]]) === 1, 'one row carried over');
    $check($pdo->query('SELECT hint_text FROM offer_freight_tariff_lines WHERE price_row_id=721')->fetchColumn() === '1/4 LKW'
        && $pdo->query('SELECT hint_text FROM offer_freight_tariff_lines WHERE price_row_id=722')->fetchColumn() === null, 'carry-over by label');

} finally {
    $pdo->exec("DROP DATABASE IF EXISTS `$db`");
}
if ($failures) { fwrite(STDERR, "$failures failure(s)\n"); exit(1); }
echo "offer_freight_row_hint_mariadb_test: OK\n";
