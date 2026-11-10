<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: zone model editing and PLZ sync on MariaDB with native prepares (as in production,
// ATTR_EMULATE_PREPARES=false). Regression for SQLSTATE[HY093] caused by a repeated named placeholder.
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferFreightZonePlzSync as Sync;
use App\Services\ZoneModelZoneEditor as Editor;
function zoneDbCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid(); $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
zoneDbCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
zoneDbCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$pdo = new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
zoneDbCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_zone_plz_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'"); // production session mode
    foreach ([
        "CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status VARCHAR(20) NOT NULL) ENGINE=InnoDB",
        "CREATE TABLE roles (id INT UNSIGNED PRIMARY KEY, code VARCHAR(50), name VARCHAR(100)) ENGINE=InnoDB",
        "CREATE TABLE user_roles (user_id INT UNSIGNED NOT NULL, role_id INT UNSIGNED NOT NULL) ENGINE=InnoDB",
        "CREATE TABLE audit_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, event_type VARCHAR(120), entity_type VARCHAR(120) NULL, entity_id VARCHAR(190) NULL, ip_address VARCHAR(64) NULL, user_agent VARCHAR(500) NULL, message TEXT NULL, new_data LONGTEXT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB",
        "CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY, offer_number VARCHAR(50), status VARCHAR(40) NOT NULL DEFAULT 'draft', sent_at DATETIME NULL, delivered_at DATETIME NULL, downloaded_at DATETIME NULL, customer_response_at DATETIME NULL, sent_edit_unlocked_at DATETIME NULL) ENGINE=InnoDB",
        "CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, data_json LONGTEXT NULL) ENGINE=InnoDB",
        "CREATE TABLE freight_zone_models (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, country_code CHAR(2) NOT NULL, name VARCHAR(180) NOT NULL, sender_location_label VARCHAR(180) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, sort_order INT UNSIGNED NOT NULL DEFAULT 100, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB",
        "CREATE TABLE freight_zone_model_zones (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, zone_model_id INT UNSIGNED NOT NULL, zone_number INT UNSIGNED NOT NULL, zone_name VARCHAR(180) NOT NULL, description TEXT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY uq_fzmmz_model_number (zone_model_id, zone_number)) ENGINE=InnoDB",
        "CREATE TABLE freight_zone_model_plz_ranges (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, zone_id INT UNSIGNED NOT NULL, plz_from VARCHAR(20) NOT NULL, plz_to VARCHAR(20) NOT NULL, label VARCHAR(180) NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY uq_fzmmr_zone_range (zone_id, plz_from, plz_to)) ENGINE=InnoDB",
        "CREATE TABLE freight_tariff_sets (id INT UNSIGNED PRIMARY KEY, name VARCHAR(190) NOT NULL, country_code CHAR(2) NOT NULL, zone_model_id INT UNSIGNED NULL) ENGINE=InnoDB",
        "CREATE TABLE freight_tariff_zones (id INT UNSIGNED PRIMARY KEY, tariff_set_id INT UNSIGNED NOT NULL, zone_number INT UNSIGNED NOT NULL, zone_name VARCHAR(120) NOT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100) ENGINE=InnoDB",
        "CREATE TABLE freight_tariff_zone_plz_ranges (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, zone_id INT UNSIGNED NOT NULL, country_code CHAR(2) NOT NULL DEFAULT 'AT', plz_from VARCHAR(12) NOT NULL, plz_to VARCHAR(12) NOT NULL, label VARCHAR(120) NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, KEY idx_zone_plz_zone (zone_id), CONSTRAINT fk_zone_plz_zone FOREIGN KEY (zone_id) REFERENCES freight_tariff_zones (id) ON DELETE CASCADE) ENGINE=InnoDB",
        "CREATE TABLE offer_freight_tariff_lines (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, block_instance_id INT UNSIGNED NULL, tariff_set_id INT UNSIGNED NOT NULL, zone_id INT UNSIGNED NULL, net_price DECIMAL(12,2) NULL, KEY fk_offer_freight_lines_set (tariff_set_id)) ENGINE=InnoDB",
        "CREATE TABLE offer_freight_matrices (id INT UNSIGNED PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, block_instance_id INT UNSIGNED NULL, source_tariff_set_id INT UNSIGNED NULL, KEY idx_offer_freight_matrices_source (source_tariff_set_id)) ENGINE=InnoDB",
    ] as $sql) $pdo->exec($sql);
    $ref = new ReflectionProperty(App\Core\Database::class, 'pdo'); $ref->setValue(null, $pdo); // Audit::log on the same connection, as in production
    $now = "'2026-10-07 13:27:05'";
    $pdo->exec("INSERT INTO users VALUES (1,'active')"); $pdo->exec("INSERT INTO roles VALUES (1,'sysadmin','Sysadmin')"); $pdo->exec('INSERT INTO user_roles VALUES (1,1)');
    $pdo->exec("INSERT INTO offers (id,offer_number,status) VALUES (658,'AN-658','draft')");
    $pdo->exec("INSERT INTO offer_block_instances VALUES (9021,658,'{}')");
    $pdo->exec("INSERT INTO freight_zone_models (id,country_code,name,created_at,updated_at) VALUES (23,'AT','Modell 23',$now,$now)");
    $pdo->exec("INSERT INTO freight_tariff_sets VALUES (51,'Satz 51','AT',23)");
    foreach ([1=>[['8010','8055']], 2=>[['74','75'],['0089','8056']]] as $n => $ranges) {
        $pdo->exec("INSERT INTO freight_tariff_zones VALUES (".(321 + $n).",51,$n,'Zone $n',".($n * 10).")");
        $pdo->exec("INSERT INTO freight_zone_model_zones (id,zone_model_id,zone_number,zone_name,sort_order,created_at,updated_at) VALUES (".(116 + $n).",23,$n,'Zone $n',".($n * 10).",$now,$now)");
        foreach ($ranges as $i => [$f, $t]) {
            $pdo->exec("INSERT INTO freight_tariff_zone_plz_ranges (zone_id,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (".(321 + $n).",'$f','$t','PLZ $f-$t',".(($i + 1) * 10).",$now,$now)");
            $pdo->exec("INSERT INTO freight_zone_model_plz_ranges (zone_id,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (".(116 + $n).",'$f','$t','PLZ $f-$t',".(($i + 1) * 10).",$now,$now)");
        }
        $pdo->exec("INSERT INTO offer_freight_tariff_lines (offer_id,block_instance_id,tariff_set_id,zone_id,net_price) VALUES (658,9021,51,".(321 + $n).",".(10 * $n).")");
    }
    $pdo->exec('INSERT INTO offer_freight_matrices VALUES (69,658,9021,51)');
    $zone = static fn(int $id): array => $pdo->query('SELECT id,zone_number,zone_name,description,sort_order FROM freight_zone_model_zones WHERE id='.$id)->fetch();
    $ranges = static fn(int $id): array => $pdo->query('SELECT id,plz_from,plz_to,label,sort_order FROM freight_zone_model_plz_ranges WHERE zone_id='.$id.' ORDER BY sort_order,id')->fetchAll();

    // Zone model: change a range, add a range (INSERT), new zone (INSERT), delete zone.
    [$a, $b] = $ranges(118);
    $saved = Editor::save($pdo, 23, ['zone_id'=>'118','revision'=>Editor::revision($zone(118), $ranges(118)),'zone_number'=>'2','zone_name'=>'Zone 2','sort_order'=>'20',
        'ranges'=>['r'.$a['id']=>['id'=>(string)$a['id'],'plz_from'=>'74','plz_to'=>'75','label'=>'PLZ 74-75'],'r'.$b['id']=>['id'=>(string)$b['id'],'plz_from'=>'8056','plz_to'=>'8900','label'=>''],'n0'=>['id'=>'0','plz_from'=>'2000','plz_to'=>'2099','label'=>'']]]);
    zoneDbCheck($saved['ok'], 'Zone save failed: '.json_encode($saved['errors'], JSON_UNESCAPED_UNICODE));
    zoneDbCheck(array_map(static fn($r) => $r['plz_from'].'-'.$r['plz_to'].'|'.$r['label'], $ranges(118)) === ['74-75|PLZ 74-75', '8056-8900|PLZ 8056-8900', '2000-2099|PLZ 2000-2099'], 'Zone ranges wrong');
    $new = Editor::save($pdo, 23, ['zone_id'=>'0','zone_number'=>'3','zone_name'=>'Zone 3','sort_order'=>'30','ranges'=>['n0'=>['plz_from'=>'23','plz_to'=>'28','label'=>'']]]);
    zoneDbCheck($new['ok'] && $new['zone_id'] > 0 && count($ranges($new['zone_id'])) === 1, 'New zone failed: '.json_encode($new['errors'], JSON_UNESCAPED_UNICODE));
    $duplicate = Editor::save($pdo, 23, ['zone_id'=>'0','zone_number'=>'3','zone_name'=>'Doppelt','ranges'=>[]]);
    zoneDbCheck(!$duplicate['ok'] && isset($duplicate['errors']['zone_number']), 'Duplicate number on MariaDB');
    zoneDbCheck(Editor::delete($pdo, 23, $new['zone_id']) && (int)$pdo->query('SELECT COUNT(*) FROM freight_zone_model_plz_ranges WHERE zone_id='.$new['zone_id'])->fetchColumn() === 0, 'Zone delete failed');

    // Sync: zone 2 differs (8056-8900 and the new 2000-2099); only zone 2 is replaced, prices untouched.
    $prices = $pdo->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
    $zone1 = $pdo->query('SELECT * FROM freight_tariff_zone_plz_ranges WHERE zone_id=322')->fetchAll();
    $preview = Sync::preview($pdo, 658, 9021, 51, 23);
    zoneDbCheck($preview['changes'] === 1 && $preview['blockers'] === [], 'Preview on MariaDB: '.json_encode($preview['blockers'], JSON_UNESCAPED_UNICODE));
    $result = Sync::apply($pdo, 1, 658, 9021, 51, $preview['revision']);
    zoneDbCheck($result['ok'] && $result['changed'] === 1, 'Sync failed on MariaDB: '.$result['message']);
    $after = $pdo->query('SELECT country_code,plz_from,plz_to,label,sort_order FROM freight_tariff_zone_plz_ranges WHERE zone_id=323 ORDER BY sort_order')->fetchAll();
    zoneDbCheck(array_map(static fn($r) => $r['country_code'].' '.$r['plz_from'].'-'.$r['plz_to'].' '.$r['label'], $after) === ['AT 74-75 PLZ 74-75', 'AT 8056-8900 PLZ 8056-8900', 'AT 2000-2099 PLZ 2000-2099'], 'Synced ranges wrong: '.json_encode($after));
    zoneDbCheck($pdo->query('SELECT * FROM freight_tariff_zone_plz_ranges WHERE zone_id=322')->fetchAll() === $zone1, 'Unchanged zone touched');
    zoneDbCheck($pdo->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll() === $prices, 'Prices changed');
    zoneDbCheck((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='offer.freight_zone_plz_synced' AND entity_id='658'")->fetchColumn() === 1, 'Audit event missing');
    zoneDbCheck(Sync::preview($pdo, 658, 9021, 51, 23)['changes'] === 0 && !$pdo->inTransaction(), 'State after sync');
    echo "PASS zone model/PLZ sync on MariaDB (native prepares): range update/insert, new zone, duplicate number, zone delete, sync of differing zone only, prices untouched, audit event.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
