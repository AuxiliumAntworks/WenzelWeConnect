<?php
declare(strict_types=1);
// Run only against the existing socket-only synthetic instance, never application data.
require dirname(__DIR__).'/vendor/autoload.php';

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-goodsvalue';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid
    || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required');
}
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1 || $server['events'] !== 'OFF') {
    throw new RuntimeException('Wrong local server');
}
$db = 'test_service_booking_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("CREATE TABLE offer_service_options (id INT PRIMARY KEY, price_mode ENUM('absolute','percent','percent_freight','man_15','man_30','man_hour','on_request') NOT NULL DEFAULT 'absolute', price_value DECIMAL(12,2))");
    $modes = ['absolute','percent','percent_freight','man_15','man_30','man_hour','on_request'];
    $insert = $pdo->prepare('INSERT INTO offer_service_options VALUES (?,?,?)');
    foreach ($modes as $index=>$mode) { $insert->execute([$index+1, $mode, '8.50']); }
    $sql = file_get_contents(dirname(__DIR__).'/_database/migrations/459_offer_service_package.sql');
    $statements = App\Database\MigrationRunner::splitStatements($sql);
    foreach ($statements as $statement) { $pdo->exec($statement); }
    $insert->execute([8, 'per_booking', '12.50']);
    $insert->execute([9, 'per_aviso', '7.40']);
    $insert->execute([10, 'per_time_slot_booking', '11.49']);
    $insert->execute([11, 'percent_freight_surcharge', '3.00']);
    $insert->execute([12, 'per_sms', '0.15']);
    $insert->execute([13, 'percent_collection', '1.50']);
    $insert->execute([14, 'absolute_collection', '15.00']);
    $insert->execute([15, 'percent_goods_value', '0.75']);
    $insert->execute([16, 'per_package', '4.25']);
    foreach ($statements as $statement) { $pdo->exec($statement); }
    $rows = $pdo->query('SELECT price_mode,price_value FROM offer_service_options ORDER BY id')->fetchAll();
    if (array_column($rows, 'price_mode') !== [...$modes, 'per_booking', 'per_aviso', 'per_time_slot_booking', 'percent_freight_surcharge', 'per_sms', 'percent_collection', 'absolute_collection', 'percent_goods_value', 'per_package'] || array_column($rows, 'price_value') !== [...array_fill(0, 7, '8.50'), '12.50', '7.40', '11.49', '3.00', '0.15', '1.50', '15.00', '0.75', '4.25']) {
        throw new RuntimeException('Repeated migration changed existing modes or booking price');
    }
    echo "offer service package MariaDB migration test passed\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
