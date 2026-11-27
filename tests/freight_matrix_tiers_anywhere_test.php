<?php
declare(strict_types=1);
/*
 * Mengenstaffeln mit „ab“ in jeder Zeile und ausdrücklichem „je <Lademittel>“ (Nutzerentscheidungen 26.11.2026,
 * _manual/frachttabelle-generator.md, Paket 2):
 * - „ab N“ in jeder Zeile (gilt bis zur nächsten Grenze); Mengen streng aufsteigend; Komplettladung nur am Ende.
 * - Enthält die Tabelle „je <Lademittel>“, gilt nur diese Kennzeichnung (VP-„ab“ ohne „je“ = Sendungspreis ab N);
 *   Tabellen ohne „je“ unverändert nach E15 (VP-„ab“ = je Lademittel).
 * - Beide Importwege (Parser „Matrix importieren“, Regel-Erkennung/Layout) gleich.
 * - FreightMatrixTierUnit::apply erhält „je …“ beim Speichern (Befund 26.11.2026).
 * - „Nach Bezeichnung sortieren“: nach Menge, ab/bis ignoriert, bei gleicher Menge exakt, bis, ab.
 */
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\FreightMatrixCatalogService;
use App\Services\FreightMatrixImportSelection;
use App\Services\FreightMatrixRowRule;
use App\Services\FreightMatrixRuleRecognizer;
use App\Services\FreightMatrixTierUnit;

$failures = [];
$check = static function (bool $ok, string $message) use (&$failures): void { if (!$ok) { $failures[] = $message; } };
$zones = "\tZone 1\tZone 2\n\tWien\tGraz\n";
$unit = ['code' => 'EUR', 'name' => 'Europalette', 'short_label' => 'EUP'];
$both = static function (string $table, string $basis) use ($zones, $unit): array {
    $parser = FreightMatrixImportSelection::validate($zones.$table, $basis);
    $rules = FreightMatrixRuleRecognizer::recognize($zones.$table, $basis, 'text', $unit);
    return ['parser' => $parser, 'regeln' => $rules['ok'] ? $rules['result'] : ['ok' => false, 'errors' => $rules['errors']]];
};
$labels = static fn(array $v): array => array_column($v['rows'] ?? [], 'label');
$infos = static fn(array $v): array => array_column($v['rows'] ?? [], 'info');

// 1. „ab“ mittendrin mit „je“ (ausdrücklich)
$mixed = "1 EUP\t10\t11\nab 2 EUP je EUP\t9\t10\nbis 10 EUP\t80\t88\nab 11 EUP\t7\t8";
foreach (['FP', 'VP'] as $basis) {
    foreach ($both($mixed, $basis) as $way => $v) {
        $check(!empty($v['ok']), "$basis/$way: gemischte Tabelle abgelehnt: ".implode(' ', $v['errors'] ?? []));
        $check($labels($v) === ['1 Pal.', 'ab 2 Pal. je Pal.', 'bis 10 Pal.', 'ab 11 Pal.'], "$basis/$way: Bezeichnungen ".json_encode($labels($v), JSON_UNESCAPED_UNICODE));
        if ($basis === 'VP') {
            $check($infos($v)[1] === 'Preis je Lademittel ab der angegebenen Menge' && $infos($v)[3] === 'Sendungspreis ab der angegebenen Menge', "$basis/$way: Info ".json_encode($infos($v), JSON_UNESCAPED_UNICODE));
            $check(abs((float)$v['rows'][1]['prices'][1] - 9.0) < 0.001 && abs((float)$v['rows'][3]['prices'][1] - 7.0) < 0.001, "$basis/$way: ab-Preise unverändert");
        }
    }
}
// 2. Ohne „je“: E15 unverändert (VP-„ab“ = je Lademittel, auch mittendrin); FP ohne Zusatz
foreach ($both("1 IBC\t10\t11\nab 2 IBC\t9\t10\nbis 10 IBC\t80\t88\nab 11 IBC\t7\t8", 'VP') as $way => $v) {
    $check($labels($v) === ['1 IBC', 'ab 2 IBC je IBC', 'bis 10 IBC', 'ab 11 IBC je IBC'], "VP ohne je/$way: E15 ".json_encode($labels($v), JSON_UNESCAPED_UNICODE));
}
foreach ($both("1 IBC\t10\t11\nab 2 IBC\t9\t10\nbis 10 IBC\t80\t88", 'FP') as $way => $v) {
    $check($labels($v) === ['1 IBC', 'ab 2 IBC', 'bis 10 IBC'], "FP ohne je/$way: ".json_encode($labels($v), JSON_UNESCAPED_UNICODE));
}
// 3. Weiterhin abgelehnt: absteigend, gleiche Menge, Komplett nicht am Ende, fremdes „je“, „je“ bei Gewicht
foreach ([
    'absteigend' => "1 EUP\t10\t11\nab 5 EUP\t9\t10\nbis 3 EUP\t80\t88",
    'gleiche Menge' => "1 EUP\t10\t11\nbis 5 EUP\t9\t10\nab 5 EUP\t80\t88",
    'Komplett nicht am Ende' => "1 EUP\t10\t11\nKomplett\t9\t10\nab 5 EUP\t80\t88",
    'fremdes je' => "1 EUP\t10\t11\nab 2 EUP je IBC\t9\t10",
] as $name => $table) {
    foreach ($both($table, 'VP') as $way => $v) { $check(empty($v['ok']), "$name/$way angenommen"); }
}
$check(is_string(FreightMatrixRowRule::parse('bis 30 kg je kg')) && is_string(FreightMatrixRowRule::parse('0,5 LDM je LDM')), '„je“ bei Gewicht/LDM nicht abgelehnt');
$parsed = FreightMatrixRowRule::parse('ab 6 je IBC');
$check(is_array($parsed) && $parsed['per_unit'] === true && $parsed['unit'] === 'IBC' && $parsed['prefix'] === 'ab', 'Einheit aus „je“ übernommen');
// 4. Speichern: Lademittel aus dem Katalog ersetzt die Quellschreibweise, „je“ bleibt
$v = FreightMatrixImportSelection::validate($zones."1 IBC\t10\t11\nbis 3 IBC\t30\t33\nab 6 IBC\t8\t9", 'VP');
$applied = FreightMatrixTierUnit::apply($v, ['code' => 'IBC', 'name' => 'IBC Container', 'label' => 'IBC-C']);
$check($labels($applied) === ['1 IBC-C', 'bis 3 IBC-C', 'ab 6 IBC-C je IBC-C'], 'apply erhält „je“: '.json_encode($labels($applied), JSON_UNESCAPED_UNICODE));
// 5. Sortierung nach Menge
$rows = array_map(static fn(string $l): array => ['row_label' => $l], ['ab 11 EUP', 'bis 10 EUP', 'Komplett', 'ab 2 EUP je EUP', '1 EUP', 'bis 2 EUP', '2 EUP', 'je weitere 100 kg', 'bis 1000 kg', 'bis 200 kg']);
usort($rows, [FreightMatrixCatalogService::class, 'compareRows']);
$check(array_column($rows, 'row_label') === ['1 EUP', '2 EUP', 'bis 2 EUP', 'ab 2 EUP je EUP', 'bis 10 EUP', 'ab 11 EUP', 'bis 200 kg', 'bis 1000 kg', 'je weitere 100 kg', 'Komplett'], 'Sortierung: '.implode(' | ', array_column($rows, 'row_label')));

if ($failures) { fwrite(STDERR, "FEHLER:\n- ".implode("\n- ", $failures)."\n"); exit(1); }
echo "OK: Mengenstaffeln mit „ab“ in jeder Zeile und „je“-Kennzeichnung (Parser, Regeln, Speichern, Sortierung).\n";
