<?php
declare(strict_types=1);
// Run only against the existing socket-only synthetic instance, never application data.
namespace App\Auth { final class Auth { public static function requirePermission(string $permission): void {} } }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void {} } }
namespace App\Services {
function require_login(): void {}
function csrf_check(): void { if (($_POST['_csrf'] ?? '') !== 'synthetic') throw new \DomainException('csrf'); }
function redirect(string $url): never { throw new \LogicException($url); }
}
namespace {
require dirname(__DIR__).'/vendor/autoload.php';

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-offerprice';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid
    || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required');
}
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1 || $server['events'] !== 'OFF') {
    throw new RuntimeException('Wrong local server');
}
$db = 'test_service_surcharge_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("CREATE TABLE offer_service_options (id INT AUTO_INCREMENT PRIMARY KEY, title TEXT, description TEXT, transit_time TEXT, service_type VARCHAR(40), category_code VARCHAR(80), category_codes_json TEXT, price_mode ENUM('absolute','percent','percent_freight','man_15','man_30','man_hour','on_request','per_booking','per_aviso','per_time_slot_booking','percent_freight_surcharge') NOT NULL DEFAULT 'absolute', price_value DECIMAL(12,2), minimum_value DECIMAL(12,2), linked_service_option_id INT, price_note TEXT, scale_json TEXT, countries_json TEXT, sector_codes_json TEXT, is_active INT, sort_order INT, created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offer_service_options(title,category_code,price_value) VALUES ('Original','piece_goods',12.50)");
    $statements=App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/411_offer_service_piece_goods_scope.sql'));
    foreach ($statements as $sql) $pdo->exec($sql);
    $pdo->exec("UPDATE offer_service_options SET piece_goods_scope='parcel' WHERE id=1");
    foreach ($statements as $sql) $pdo->exec($sql);
    $row=$pdo->query('SELECT * FROM offer_service_options WHERE id=1')->fetch();
    if ($row['piece_goods_scope']!=='parcel' || $row['title']!=='Original' || $row['price_value']!=='12.50') throw new RuntimeException('Repeated migration lost data');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_SERVER['REQUEST_METHOD']='POST';$_GET=[];
    $post=['_csrf'=>'synthetic','id'=>1,'title'=>'Synthetischer Zuschlag','service_type'=>'additional_service','category_codes'=>['piece_goods'],'piece_goods_scope'=>'both','price_mode'=>'absolute','price_value'=>'12,50','is_active'=>'1'];
    foreach (['both','parcel','standard'] as $scope) {
        $_POST=array_replace($post,['piece_goods_scope'=>$scope]);
        try {(new App\Services\OfferServicesSettingsService())->handle('/system/settings/services');}
        catch (LogicException $e) {if ($e->getMessage()!=='/system/settings/services?saved=1') throw $e;}
        if ($pdo->query('SELECT piece_goods_scope FROM offer_service_options WHERE id=1')->fetchColumn()!==$scope) throw new RuntimeException('Real settings save failed');
    }
    $_POST=array_replace($post,['id'=>0]);
    try {(new App\Services\OfferServicesSettingsService())->handle('/system/settings/services');}
    catch (LogicException $e) {if ($e->getMessage()!=='/system/settings/services?saved=1') throw $e;}
    $id=(int)$pdo->query('SELECT MAX(id) FROM offer_service_options')->fetchColumn();$_POST['id']=$id;unset($_POST['piece_goods_scope']);
    try {(new App\Services\OfferServicesSettingsService())->handle('/system/settings/services');}
    catch (LogicException $e) {if ($e->getMessage()!=='/system/settings/services?saved=1') throw $e;}
    if ($pdo->query('SELECT piece_goods_scope FROM offer_service_options WHERE id='.$id)->fetchColumn()!=='both') throw new RuntimeException('Old form reset assignment');
    echo "Piece goods MariaDB 10.11: INSTANT repeat migration, original values, real settings create/update/reload and old form preservation passed.\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
}
