<?php
declare(strict_types=1);
// Synthetic zone model data (shape of production model 23) for zone model tests.
function zone_model_fixture_pdo(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('CREATE TABLE freight_zone_models (id INTEGER PRIMARY KEY,country_code TEXT,name TEXT,sender_location_label TEXT,description TEXT,is_parcel_shipping INTEGER DEFAULT 0,is_active INTEGER,sort_order INTEGER,created_at TEXT,updated_at TEXT)');
    $pdo->exec('CREATE TABLE freight_zone_model_zones (id INTEGER PRIMARY KEY AUTOINCREMENT,zone_model_id INTEGER NOT NULL,zone_number INTEGER NOT NULL,zone_name TEXT NOT NULL,description TEXT,sort_order INTEGER NOT NULL DEFAULT 100,created_at TEXT NOT NULL,updated_at TEXT NOT NULL,UNIQUE(zone_model_id,zone_number))');
    $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INTEGER PRIMARY KEY AUTOINCREMENT,zone_id INTEGER NOT NULL,plz_from TEXT NOT NULL,plz_to TEXT NOT NULL,label TEXT,sort_order INTEGER NOT NULL DEFAULT 100,created_at TEXT NOT NULL,updated_at TEXT NOT NULL,UNIQUE(zone_id,plz_from,plz_to))');
    $pdo->exec("INSERT INTO freight_zone_models VALUES (23,'AT','AT_AT_8402_WERNDORF_10_6 Zonen','8402 Werndorf',NULL,0,1,100,'2026-10-07','2026-10-07')");
    $ranges = [1=>[['8010','8055']],2=>[['74','75'],['0089','8056']],3=>[['23','28'],['70','73'],['90','94']],4=>[['10','15'],['20','22'],['30','37'],['40','40'],['43','46'],['48','51'],['53','57'],['95','98']],5=>[['38','39'],['41','42'],['47','47'],['52','52'],['60','64'],['99','99']],6=>[['65','69']]];
    $zone = $pdo->prepare("INSERT INTO freight_zone_model_zones (id,zone_model_id,zone_number,zone_name,sort_order,created_at,updated_at) VALUES (?,23,?,?,?,'2026-10-07','2026-10-07')");
    $range = $pdo->prepare("INSERT INTO freight_zone_model_plz_ranges (zone_id,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,'2026-10-07','2026-10-07')");
    foreach ($ranges as $number => $list) {
        $zone->execute([116 + $number, $number, 'Zone '.$number, $number * 10]);
        foreach ($list as $i => [$from, $to]) $range->execute([116 + $number, $from, $to, 'PLZ '.($from === $to ? $from : $from.'-'.$to), ($i + 1) * 10]);
    }
    return $pdo;
}
