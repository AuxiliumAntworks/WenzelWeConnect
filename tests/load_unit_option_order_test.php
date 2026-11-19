<?php
declare(strict_types=1);

// Nutzerauftrag 11.11.2026 (global): Jedes Dropdown mit Lademittellisten in alphabetischer Reihenfolge.
require __DIR__.'/../app/bootstrap.php';

use App\Services\LoadUnitOptionOrder;

function luoAssert(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

$map = ['IM_45'=>'13,6 Trailer / 45 "', 'WB'=>'7,45 Wechselbrücke', 'UP'=>'Überpalette', 'EUP'=>'Europalette', 'hp'=>'halbe Palette', 'PK'=>'Paket', 'SEA40'=>'40 ft Reefer', 'SEA20'=>'20 ft Reefer'];
$sorted = LoadUnitOptionOrder::sortMap($map);
luoAssert(array_values($sorted) === ['7,45 Wechselbrücke', '13,6 Trailer / 45 "', '20 ft Reefer', '40 ft Reefer', 'Europalette', 'halbe Palette', 'Paket', 'Überpalette'], 'sortMap: deutsch, Zahlen numerisch, Umlaute/Großschreibung');
luoAssert($sorted['UP'] === 'Überpalette' && count($sorted) === count($map), 'sortMap: Schlüssel bleiben erhalten');

$rows = [['code'=>'B','name'=>'Kiste'], ['code'=>'A','name'=>'Bund'], ['code'=>'C','name'=>'Bund']];
$r = LoadUnitOptionOrder::sortRows($rows);
luoAssert(array_column($r, 'code') === ['A', 'C', 'B'] && array_is_list($r), 'sortRows: nach name, gleicher Name stabil nach code, Liste bleibt Liste');
$r = LoadUnitOptionOrder::sortRows([['code'=>'X','name'=>'Zz','label'=>'Aa'], ['code'=>'Y','name'=>'Aa','label'=>'Zz']], static fn(array $row): string => $row['label']);
luoAssert(array_column($r, 'code') === ['X', 'Y'], 'sortRows: eigene Bezeichnungsfunktion');
luoAssert(LoadUnitOptionOrder::sortRows([]) === [] && LoadUnitOptionOrder::sortMap([]) === [], 'leere Listen');

// labels() liefert sortiert (SQLite, synthetische Daten).
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE freight_pallet_types (id INTEGER PRIMARY KEY, code TEXT, name TEXT, short_label TEXT, length_cm REAL, width_cm REAL, is_active INT, sort_order INT)');
foreach ([['PAKET','Paket',990], ['IM_45','13,6 Trailer',100], ['EUP','Europalette',100], ['GB','Gitterbox',500]] as [$c, $n, $s]) {
    $pdo->prepare('INSERT INTO freight_pallet_types (code,name,is_active,sort_order) VALUES (?,?,1,?)')->execute([$c, $n, $s]);
}
luoAssert(array_keys(\App\Services\LoadEquipmentCatalogService::labels($pdo)) === ['IM_45', 'EUP', 'GB', 'PAKET'], 'labels(): alphabetisch');

// Alle bekannten Lademittel-Auswahlen verwenden die gemeinsame Sortierung.
$root = dirname(__DIR__);
foreach ([
    'app/Views/offers/freight.php' => 3,
    'app/Views/offers/freight-template.php' => 1,
    'app/Views/offers/freight-loading-units.php' => 1, // Basis-Lademittel-Picker, Nutzerauftrag 12.11.2026
    'app/Views/tools/trailer-loading-item.php' => 1,
    'app/Views/settings/tariff-matrix.php' => 1,
    'app/Views/system/tariffs.php' => 1,
    'app/Views/settings/matrix-admin.php' => 1,
    'app/Views/settings/tariff-matrix-index.php' => 1,
    'app/Views/intermodal/relation.php' => 1,
    'app/Services/SeaFreightRenderer.php' => 1,
    'app/Services/PublicRequestService.php' => 1,
    'app/Services/InternalTransportRequestService.php' => 1,
    'app/Services/LoadEquipmentCatalogService.php' => 1,
] as $file => $min) {
    luoAssert(substr_count((string)file_get_contents($root.'/'.$file), 'LoadUnitOptionOrder::') >= $min, "$file nutzt LoadUnitOptionOrder");
}

echo "load_unit_option_order_test: OK\n";
