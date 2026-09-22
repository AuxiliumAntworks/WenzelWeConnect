<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferExternalOrderService as Orders;
use App\Services\OfferOperationalDataService;

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') { throw new RuntimeException('Not the isolated synthetic instance'); }
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1) { throw new RuntimeException('Unexpected database server'); }
$database = 'weconnect_external_orders_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY, shippingnet_order_number VARCHAR(100) NULL, updated_at DATETIME NULL, status VARCHAR(30)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offers VALUES(1,'SN-ALT',NULL,'accepted')");
    $pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/337_offer_external_order_numbers.sql'));
    $original = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    if ($original['external_order_numbers_json'] !== null || $original['shippingnet_order_number'] !== 'SN-ALT') { throw new RuntimeException('Migration altered legacy value'); }
    $service = new Orders();
    $change = $service->update($pdo,1,['order_action'=>'add','order_system'=>'translogica','order_number'=>'TL-123']);
    if (count($change['after']['external_order_numbers']) !== 2) { throw new RuntimeException('Mixed orders not persisted'); }
    $service->update($pdo,1,['order_action'=>'remove','order_key'=>Orders::key(['system'=>'shippingnet','number'=>'SN-ALT'])]);
    $saved = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    if (Orders::rows($saved) !== [['system'=>'translogica','number'=>'TL-123']] || $saved['shippingnet_order_number'] !== null || $saved['status'] !== 'accepted') { throw new RuntimeException('Remove or status preservation failed'); }
    try { (new OfferOperationalDataService())->updateShippingnetOrderNumber($pdo,1,'STALE'); throw new LogicException('Old form overwrote list'); } catch (InvalidArgumentException) {}
    echo "External orders MariaDB: migration preserves legacy data, locked add/remove and stale-form protection passed.\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
