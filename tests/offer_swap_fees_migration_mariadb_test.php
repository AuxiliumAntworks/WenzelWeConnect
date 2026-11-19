<?php
declare(strict_types=1);

// Nutzerauftrag 11.11.2026: Migration 500 (Bausteinstandard Tauschgebühren) gegen die isolierte MariaDB.
// Nutzt nur den Socket aus tools/local-test/mariadb.sh, legt eine Zufallsdatenbank an und löscht sie wieder.
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\OfferSwapFeeService as Swap;

$socket = getenv('WECONNECT_TEST_MARIADB_SOCKET') ?: '/private/tmp/weconnect-mariadb-'.posix_getuid().'/mysql.sock';
if (!file_exists($socket)) { fwrite(STDERR, "MariaDB-Testinstanz fehlt: $socket\n"); exit(1); }
$pdo = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', get_current_user(), '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db = 'wc_swap_'.bin2hex(random_bytes(4));
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) { $failures++; fwrite(STDERR, "FAIL: $label\n"); } };
try {
    $pdo->exec("USE `$db`");
    $pdo->exec("CREATE TABLE offer_blocks (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(120) NOT NULL UNIQUE,
        default_content LONGTEXT NULL, default_data_json LONGTEXT NULL, updated_at DATETIME NULL)");
    // Produktivstand 11.11.2026 (Inhalt und Datenstruktur, gekürzt auf die relevanten Schlüssel)
    $prodContent = '{"time":1779513883113,"blocks":[{"id":"zI90GTX8AM","type":"paragraph","data":{"text":"€ 3,00 pro Europalette&nbsp;"}}],"version":"2.31.6"}';
    $prodData = '{"amount":"","percent":"","scale_rows":[],"page_break_before":false,"loaded_from_block":true}';
    $insert = $pdo->prepare('INSERT INTO offer_blocks (code, default_content, default_data_json) VALUES (?, ?, ?)');
    $insert->execute(['surcharge.swap_fees', $prodContent, $prodData]);
    $insert->execute(['surcharge.length', 'unverändert', '{"a":1}']);
    $sql = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/500_offer_swap_fees_default_rows.sql');
    $pdo->exec($sql);
    $row = $pdo->query("SELECT * FROM offer_blocks WHERE code='surcharge.swap_fees'")->fetch();
    $data = json_decode((string)$row['default_data_json'], true);
    $check($data['loaded_from_block'] === true && $data['scale_rows'] === [], 'existing keys kept');
    $check($data['swap_fees']['rows'][0] === ['loading_unit_code' => 'EUR_120X80', 'loading_unit' => 'Europalette', 'price' => '3.00', 'note' => ''], 'row stored');
    $state = Swap::editorState((string)$row['default_content'], $data);
    $check($state['suggested'] === false && count($state['rows']) === 1 && $state['text'] === '', 'hash matches PHP');
    $check(trim(strip_tags(editorjs_html((string)$row['default_content']))) === '€ 3,00 pro Europalette', 'visible text as before');
    $other = $pdo->query("SELECT default_content, default_data_json, updated_at FROM offer_blocks WHERE code='surcharge.length'")->fetch();
    $check($other['default_content'] === 'unverändert' && $other['default_data_json'] === '{"a":1}' && $other['updated_at'] === null, 'other block untouched');

    // Spätere Pflege bleibt bei erneuter Ausführung erhalten
    [$edited, $editedData] = Swap::forSave(['code' => 'surcharge.swap_fees'], '', $data, [Swap::PRESENT => '1', 'swap_fees' => [['loading_unit' => 'Gitterbox', 'price' => '5', 'note' => '']]]);
    $pdo->prepare("UPDATE offer_blocks SET default_content=?, default_data_json=? WHERE code='surcharge.swap_fees'")->execute([$edited, json_encode($editedData, JSON_UNESCAPED_UNICODE)]);
    $pdo->exec($sql);
    $again = $pdo->query("SELECT default_content FROM offer_blocks WHERE code='surcharge.swap_fees'")->fetchColumn();
    $check($again === $edited, 'rerun keeps later maintenance');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS `$db`");
}
if ($failures) { fwrite(STDERR, "$failures failure(s)\n"); exit(1); }
echo "offer_swap_fees_migration_mariadb_test: OK\n";
