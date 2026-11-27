<?php
declare(strict_types=1);
/*
 * Teil von tests/freight_table_generator_browser_test.cjs: Der im Browser aus der ausgefüllten Generator-Datei
 * eingelesene Tabellentext (stdin) durchläuft den Importweg aus OfferFreightSaveService:
 * FreightTableHeaderBlock::strip → FreightMatrixImportSelection::validate → Rückfall FreightMatrixRuleRecognizer.
 * Aufruf: php … <Preisbasis> <Zonenangaben> <Lademittelcode>
 */
require dirname(__DIR__, 2).'/app/bootstrap.php';
[$basis, $zoneKind, $unit] = [$argv[1] ?? 'GW', $argv[2] ?? 'postal', $argv[3] ?? 'IBC'];
$text = App\Services\FreightTableHeaderBlock::strip((string)stream_get_contents(STDIN));
$validation = App\Services\FreightMatrixImportSelection::validate($text, $basis);
$way = 'parser';
if (empty($validation['ok'])) {
    $ruled = App\Services\FreightMatrixRuleRecognizer::recognize($text, $basis, $zoneKind, ['code' => $unit, 'name' => $unit, 'short_label' => $unit]);
    $way = 'regeln';
    $validation = $ruled['ok'] ? $ruled['result'] : ['ok' => false, 'errors' => $ruled['errors']];
}
echo json_encode([
    'ok' => !empty($validation['ok']), 'way' => $way, 'errors' => $validation['errors'] ?? [],
    'zones' => count($validation['zone_numbers'] ?? []), 'rows' => array_column($validation['rows'] ?? [], 'label'),
    'hints' => array_values(array_filter(array_column($validation['rows'] ?? [], 'hint'))),
    'additional' => array_values(array_filter(array_column($validation['rows'] ?? [], 'is_additional_weight'))),
    'first_price' => $validation['rows'][0]['prices'][1] ?? null,
    'zone_text' => json_encode($validation['metadata'] ?? [], JSON_UNESCAPED_UNICODE),
], JSON_UNESCAPED_UNICODE);
