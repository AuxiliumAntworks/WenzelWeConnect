<?php
declare(strict_types=1);

/*
 * Nutzerauftrag 09.11.2026 (Konzept Frachtmatrix-Vereinheitlichung, Schritt 3, E6/E9/E10):
 * Lageerkennung durch die KI mit festen, synthetischen KI-Antworten. Kein echter KI-Aufruf.
 * Geprüft: sicheres Payload (kein Speichern, keine Werkzeuge, strenges Schema mit nur vorhandenen
 * Zellkennungen), Formularkontext inklusive Zonenangaben, bearbeitbare Anweisung, Ergebnis über die
 * gemeinsame Prüfung, Korrekturrunde, Abbruch, Screenshot-Abschrift und Einstellungen.
 */

require_once __DIR__.'/../app/bootstrap.php';

use App\Services\AiRecognitionCatalog;
use App\Services\AiRequestLogService;
use App\Services\FreightMatrixAiLayout;
use App\Services\FreightMatrixAiService;

$failures = [];
function layoutCheck(bool $ok, string $why): void { global $failures; if (!$ok) { $failures[] = $why; } }

$source = (string)file_get_contents(__DIR__.'/fixtures/freight_matrix_sections_synthetic.tsv');
$good = [
    'status'=>'ok', 'abort_reasons'=>[],
    'zones'=>[['header'=>null, 'cells'=>['R1C2', 'R2C2']], ['header'=>null, 'cells'=>['R1C3', 'R2C3']], ['header'=>null, 'cells'=>['R1C4']]],
    'rows'=>[['label'=>['R4C1'], 'hint'=>null], ['label'=>['R5C1'], 'hint'=>null]],
    'prices'=>[['R4C2', 'R4C3', 'R4C4'], ['R5C2', 'R5C3', 'R5C4']],
    'ignored'=>[['cells'=>'R6C1:R8C4', 'reason'=>'Abschnitt Euro Paletten']],
];
$respond = static fn(array $data): array => ['status'=>'completed', 'output'=>[['type'=>'message', 'content'=>[['type'=>'output_text', 'text'=>json_encode($data)]]]], 'usage'=>['input_tokens'=>10, 'output_tokens'=>20, 'total_tokens'=>30]];
$logs = [];
$log = new AiRequestLogService(static function ($row) use (&$logs) { $logs[] = $row; });
$config = ['enabled'=>true, 'api_key'=>'synthetic', 'model'=>'test', 'additional_instructions'=>'Synthetische Zusatzregel.', 'layout_instructions'=>''];

// 1. Erfolgreiche Lageerkennung, Payload und Ergebnis.
$payloads = [];
$transport = static function ($payload, $key) use ($good, $respond, &$payloads) { $payloads[] = $payload; return $respond($good); };
$result = (new FreightMatrixAiService($transport, $config, $log))->extractLayout($source, 'PP', 'postal', ['country_code'=>'AT', 'load_unit'=>'Paket']);
$payload = $payloads[0] ?? [];
$input = json_decode((string)($payload['input'][0]['content'] ?? '{}'), true);
layoutCheck(($payload['store'] ?? null) === false && !isset($payload['tools']), 'Payload: kein Speichern beim Anbieter, keine Werkzeuge.');
layoutCheck(($payload['text']['format']['strict'] ?? null) === true && ($payload['text']['format']['name'] ?? '') === 'freight_matrix_layout', 'Payload: strenges Lageschema.');
layoutCheck(in_array('R4C2', $payload['text']['format']['schema']['properties']['rows']['items']['properties']['label']['items']['enum'] ?? [], true)
    && !in_array('R99C1', $payload['text']['format']['schema']['properties']['rows']['items']['properties']['label']['items']['enum'] ?? [], true), 'Schema: nur vorhandene Zellkennungen.');
layoutCheck(($input['selected_price_basis'] ?? '') === 'PP' && ($input['selected_zone_kind'] ?? '') === 'postal' && ($input['selected_matrix']['load_unit'] ?? '') === 'Paket', 'Kontext: Preisbasis, Zonenangaben und Lademittel übergeben.');
layoutCheck(str_contains((string)$payload['instructions'], 'nur die Lage der Werte') && str_contains((string)$payload['instructions'], 'Synthetische Zusatzregel.') && str_contains((string)$payload['instructions'], 'Technischer Vertrag'), 'Anweisung: Standardtext, Zusatzregeln und fester Vertrag.');
layoutCheck(!str_contains(json_encode($payload, JSON_UNESCAPED_UNICODE), 'matrix_type'), 'Schema enthält keine Bedeutungsfelder mehr.');
$preview = $result['preview'] ?? [];
layoutCheck(!empty($preview['ok']) && ($preview['schema'] ?? '') === 'parcel_weight_zones' && ($preview['rows'][1]['weight_to_kg'] ?? null) === 31.5 && ($preview['rows'][0]['prices'][2] ?? null) === 11.2, 'Ergebnis über die gemeinsame Prüfung.');
layoutCheck(($result['price_contract_version'] ?? null) === 3 && ($result['zone_kind'] ?? '') === 'postal' && ($result['layout'] ?? null) === $good, 'Ergebnis enthält Lage, Zonenangabe und Vertragsversion.');
layoutCheck(count($logs) === 1, 'Ein protokollierter KI-Aufruf.');

// 2. Bearbeitete Anweisung aus den Einstellungen ersetzt den Standardtext, der Vertrag bleibt.
$payloads = [];
(new FreightMatrixAiService($transport, ['layout_instructions'=>'Eigene Anweisung XY.'] + $config, $log))->extractLayout($source, 'PP', 'postal');
layoutCheck(str_starts_with((string)($payloads[0]['instructions'] ?? ''), 'Eigene Anweisung XY.') && !str_contains((string)$payloads[0]['instructions'], 'nur die Lage der Werte') && str_contains((string)$payloads[0]['instructions'], 'Technischer Vertrag'), 'Bearbeitete Anweisung wird verwendet.');

// 3. Fehlerhafte Lage: Korrekturrunde mit der Prüfmeldung, danach Erfolg.
$wrong = $good;
$wrong['prices'][0] = ['R5C2', 'R4C3', 'R4C4'];
$calls = 0; $second = null;
$correcting = static function ($payload) use ($wrong, $good, $respond, &$calls, &$second) { $calls++; if ($calls === 2) { $second = $payload; } return $respond($calls === 1 ? $wrong : $good); };
$corrected = (new FreightMatrixAiService($correcting, $config, $log))->extractLayout($source, 'PP', 'postal');
layoutCheck($calls === 2 && !empty($corrected['preview']['ok']), 'Korrekturrunde führt zum geprüften Ergebnis.');
layoutCheck(str_contains((string)json_encode($second['input'] ?? [], JSON_UNESCAPED_UNICODE), 'Schnittpunkt'), 'Korrekturrunde enthält die Prüfmeldung.');

// 4. Dauerhaft falsche Lage: keine Übernahme, verständliche Meldung.
try {
    (new FreightMatrixAiService(static fn() => $respond($wrong), $config, $log))->extractLayout($source, 'PP', 'postal');
    layoutCheck(false, 'Falsche Lage wurde übernommen.');
} catch (RuntimeException $e) {
    layoutCheck($e->getCode() === 422 && str_contains($e->getMessage(), 'Es wurden keine Daten importiert'), 'Falsche Lage wird abgewiesen.');
}

// 5. Abbruch der KI mit Grund.
try {
    (new FreightMatrixAiService(static fn() => $respond(['status'=>'abort', 'abort_reasons'=>['R4C2 unklar'], 'zones'=>[], 'rows'=>[], 'prices'=>[], 'ignored'=>[]]), $config, $log))->extractLayout($source, 'PP', 'postal');
    layoutCheck(false, 'Abbruch wurde übernommen.');
} catch (RuntimeException $e) {
    layoutCheck(str_contains($e->getMessage(), 'R4C2 unklar'), 'Abbruchgrund wird gemeldet.');
}

// 6. Ungültige Antworten, unbekannte Zellkennung, fehlende Auswahl.
foreach ([['status'=>'ok'], $good + ['matrix_type'=>'x'], array_replace($good, ['rows'=>[['label'=>['R99C1'], 'hint'=>null]]])] as $index => $bad) {
    try { (new FreightMatrixAiService(static fn() => $respond($bad), $config, $log))->extractLayout($source, 'PP', 'postal'); layoutCheck(false, 'Ungültige Antwort '.$index.' übernommen.'); }
    catch (RuntimeException) {}
}
foreach ([['', 'postal'], ['PP', ''], ['PP', 'plz']] as [$basis, $kind]) {
    try { (new FreightMatrixAiService(static fn() => $respond($good), $config, $log))->extractLayout($source, $basis, $kind); layoutCheck(false, 'Fehlende Auswahl übernommen.'); }
    catch (RuntimeException $e) { layoutCheck($e->getCode() === 422, 'Fehlende Auswahl: verständliche Meldung.'); }
}

// 7. Screenshot: erst unveränderte Abschrift, dann Lageerkennung auf der Abschrift.
if (function_exists('imagecreatetruecolor')) {
    $canvas = imagecreatetruecolor(300, 80); imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    ob_start(); imagepng($canvas); $png = (string)ob_get_clean();
    $lines = array_map(static fn(string $line): array => explode("\t", $line), explode("\n", rtrim($source, "\n")));
    $grid = [];
    foreach ($lines as $r => $cells) { foreach ($cells as $c => $text) { if ($text !== '') { $grid[] = ['r'=>$r + 1, 'c'=>$c + 1, 't'=>$text]; } } }
    $step = 0; $names = [];
    $imageTransport = static function ($payload) use (&$step, &$names, $grid, $good, $respond) {
        $step++; $names[] = $payload['text']['format']['name'];
        return $step === 1 ? $respond(['source_image_complete'=>true, 'read_errors'=>[], 'source_grid'=>$grid]) : $respond($good);
    };
    $image = (new FreightMatrixAiService($imageTransport, $config, $log))->extractLayoutImage($png, 'PP', 'postal');
    layoutCheck($names === ['freight_matrix_transcription', 'freight_matrix_layout'] && !empty($image['preview']['ok']) && isset($image['source'], $image['source_image']), 'Screenshot: Abschrift, dann Lageerkennung.');
}

// 8. Einstellungen: Testschalter standardmäßig aus, Anweisung als reiner Text mit Standardwert.
$definition = AiRecognitionCatalog::all()['freight_matrix'];
layoutCheck(($definition['options']['use_layout_import']['default'] ?? null) === false, 'Testschalter ist standardmäßig aus.');
layoutCheck(($definition['text_fields']['layout_instructions']['default'] ?? '') === FreightMatrixAiLayout::DEFAULT_INSTRUCTIONS && mb_strlen(FreightMatrixAiLayout::DEFAULT_INSTRUCTIONS) <= 6000, 'Standardanweisung passt in das Textfeld.');
$profiles = AiRecognitionCatalog::profiles(['model'=>'x', 'additional_instructions'=>'']);
layoutCheck($profiles['freight_matrix']['use_layout_import'] === false && $profiles['freight_matrix']['layout_instructions'] === FreightMatrixAiLayout::DEFAULT_INSTRUCTIONS, 'Profilvorgaben für den neuen Ablauf.');
layoutCheck(!isset($profiles['mail_offer']['layout_instructions']) && !isset(AiRecognitionCatalog::all()['mail_offer']['text_fields_title']), 'Andere Erkennungen unverändert.');

if ($failures) { fwrite(STDERR, "FEHLER\n- ".implode("\n- ", $failures)."\n"); exit(1); }
echo "OK: Lageerkennung mit festen KI-Antworten\n";
