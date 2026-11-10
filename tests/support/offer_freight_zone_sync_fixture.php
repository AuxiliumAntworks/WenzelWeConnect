<?php
declare(strict_types=1);
// Synthetic offer 658 / tariff set 51 / zone model 23 (shape from production, synthetic content) for PLZ sync tests.
require_once __DIR__.'/zone_model_fixture.php';
function offer_freight_zone_sync_fixture(): PDO
{
    $pdo = zone_model_fixture_pdo();
    $pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY,status TEXT)");
    $pdo->exec("CREATE TABLE roles (id INTEGER PRIMARY KEY,code TEXT,name TEXT)");
    $pdo->exec("CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER)");
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'inactive')");
    $pdo->exec("INSERT INTO roles VALUES (1,'sysadmin','Sysadmin'),(2,'admin','Admin')");
    $pdo->exec("INSERT INTO user_roles VALUES (1,1),(2,2),(3,1)");
    $pdo->exec("CREATE TABLE offers (id INTEGER PRIMARY KEY,offer_number TEXT,status TEXT,sent_at TEXT,delivered_at TEXT,downloaded_at TEXT,customer_response_at TEXT,sent_edit_unlocked_at TEXT)");
    $pdo->exec("INSERT INTO offers (id,offer_number,status) VALUES (658,'AN-658','draft'),(700,'AN-700','draft')");
    $pdo->exec("CREATE TABLE offer_block_instances (id INTEGER PRIMARY KEY,offer_id INTEGER,data_json TEXT)");
    $pdo->exec("INSERT INTO offer_block_instances VALUES (9021,658,'{}'),(9500,700,'{}')");
    $pdo->exec("CREATE TABLE freight_tariff_sets (id INTEGER PRIMARY KEY,name TEXT,country_code TEXT,zone_model_id INTEGER,matrix_key TEXT)");
    $pdo->exec("INSERT INTO freight_tariff_sets VALUES (51,'AT 8402 Werndorf → AT · 6 Zonen','AT',23,'offer_import_x')");
    $pdo->exec("CREATE TABLE freight_tariff_zones (id INTEGER PRIMARY KEY,tariff_set_id INTEGER,zone_number INTEGER,zone_name TEXT,sort_order INTEGER)");
    $pdo->exec("CREATE TABLE freight_tariff_zone_plz_ranges (id INTEGER PRIMARY KEY AUTOINCREMENT,zone_id INTEGER,country_code TEXT,plz_from TEXT,plz_to TEXT,label TEXT,sort_order INTEGER,created_at TEXT,updated_at TEXT)");
    $pdo->exec("CREATE TABLE offer_freight_tariff_lines (id INTEGER PRIMARY KEY,offer_id INTEGER,block_instance_id INTEGER,tariff_set_id INTEGER,zone_id INTEGER,net_price REAL)");
    $pdo->exec("CREATE TABLE offer_freight_matrices (id INTEGER PRIMARY KEY,offer_id INTEGER,block_instance_id INTEGER,source_tariff_set_id INTEGER)");
    $pdo->exec("INSERT INTO offer_freight_matrices VALUES (69,658,9021,51)");
    // Tariff copy of the model: identical, except zone 1 (old PLZ) and zone 7 (not in the model).
    $model = $pdo->query('SELECT z.zone_number,r.plz_from,r.plz_to,r.label FROM freight_zone_model_zones z JOIN freight_zone_model_plz_ranges r ON r.zone_id=z.id WHERE z.zone_model_id=23 ORDER BY z.zone_number,r.sort_order')->fetchAll();
    $zone = $pdo->prepare('INSERT INTO freight_tariff_zones VALUES (?,51,?,?,?)');
    $range = $pdo->prepare("INSERT INTO freight_tariff_zone_plz_ranges (zone_id,country_code,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (?,'AT',?,?,?,?,'2026-10-07','2026-10-07')");
    foreach (range(1, 7) as $n) $zone->execute([321 + $n, $n, 'Zone '.$n, $n * 10]);
    $sort = 0;
    foreach ($model as $r) { if ((int)$r['zone_number'] === 1) continue; $range->execute([321 + (int)$r['zone_number'], $r['plz_from'], $r['plz_to'], $r['label'], $sort += 10]); }
    $range->execute([322, '8000', '8099', 'PLZ 8000-8099', 10]);
    $range->execute([328, '1010', '1239', 'PLZ 1010-1239', 10]);
    $line = $pdo->prepare('INSERT INTO offer_freight_tariff_lines (offer_id,block_instance_id,tariff_set_id,zone_id,net_price) VALUES (658,9021,51,?,?)');
    foreach (range(322, 328) as $i => $zoneId) $line->execute([$zoneId, 30 + $i]);
    return $pdo;
}
