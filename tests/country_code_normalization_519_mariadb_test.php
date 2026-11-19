<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

function ccCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
ccCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
ccCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', $options);
$database = 'weconnect_country_519_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec("CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY, country_code CHAR(2) NOT NULL DEFAULT 'AT', updated_at DATETIME NOT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_addresses(id INT UNSIGNED PRIMARY KEY, country_code CHAR(2) NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB");
    $sql = (string)file_get_contents(__DIR__.'/../_database/migrations/519_normalize_cas_country_codes.sql');
    preg_match_all("/SET country_code = '([A-Z]{2})'.*?\\nWHERE country_code = '([A-Z]{1,2})' AND id IN \\(([0-9, ]+)\\)/s", $sql, $groups, PREG_SET_ORDER);
    $expected = [];
    $insert = $pdo->prepare("INSERT INTO customers VALUES(?, ?, '2026-07-09 00:00:00')");
    foreach ($groups as [, $new, $old, $ids]) {
        foreach (array_map('intval', explode(',', $ids)) as $id) {
            $insert->execute([$id, $old]);
            $expected[$id] = $new;
        }
    }
    ccCheck(count($expected) === 95, 'Erwartet 95 Unternehmen, gefunden '.count($expected));
    // Unbeteiligte und parallel bereits korrigierte bzw. anders geänderte Datensätze.
    $pdo->exec("INSERT INTO customers VALUES(1, 'D', '2026-07-09 00:00:00'), (2, 'AT', '2026-07-09 00:00:00')");
    $someId = array_key_first($expected);
    $pdo->exec("UPDATE customers SET country_code = 'LU' WHERE id = ".(int)$someId);
    $pdo->exec("INSERT INTO customer_addresses VALUES(1257, '', '2026-01-01'), (1272, NULL, '2026-01-01'), (1261, '', '2026-01-01'), (1310, 'AT', '2026-01-01'), (999, '', '2026-01-01')");
    foreach ([1, 2] as $_) {
        foreach (App\Database\MigrationRunner::splitStatements($sql) as $statement) { $pdo->exec($statement); }
    }
    $rows = $pdo->query('SELECT id, country_code FROM customers')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($expected as $id => $new) {
        ccCheck($rows[$id] === ($id === $someId ? 'LU' : $new), 'Unternehmen '.$id.': '.$rows[$id]);
    }
    ccCheck($rows[1] === 'D' && $rows[2] === 'AT', 'Nicht belegte Datensätze unverändert');
    $addresses = $pdo->query('SELECT id, country_code FROM customer_addresses')->fetchAll(PDO::FETCH_KEY_PAIR);
    ccCheck($addresses === [999 => '', 1257 => 'DK', 1261 => 'BE', 1272 => 'RO', 1310 => 'AT'], 'Niederlassungen: '.json_encode($addresses));
    ccCheck((int)$pdo->query("SELECT COUNT(*) FROM customers WHERE CHAR_LENGTH(country_code) <> 2 AND id <> 1")->fetchColumn() === 0, 'Keine Einbuchstaben-Codes mehr');
    echo "Migration 519: 95 Unternehmen und 4 Niederlassungen auf ISO-Code, wiederholbar, unbeteiligte und parallel geänderte Werte erhalten.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
