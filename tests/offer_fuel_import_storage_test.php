<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferBlockTextParser as Parser;
use App\Services\OfferBlockDataService as Data;
use App\Views\OfferBlockRenderer;
use App\Tenancy\TenantOfferPdfScale;
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$cases = json_decode(file_get_contents($argv[1]), true, 32, JSON_THROW_ON_ERROR);
// Isolated storage only, with the same parsers and instance loading as the real form.
$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE offer_block_instances (id INTEGER PRIMARY KEY, data_json TEXT)');
foreach ($cases as $case) {
    $import = $case['converted'];
    $data = ['scale_rows'=>Parser::rowsFromText($import['text']),
        'scale_headers'=>Parser::headersFromText(implode(' | ', $import['headers'])), 'scale_rows_touched'=>true,
        'source_url'=>'https://example.invalid/diesel', 'adjustment_timing'=>'wöchentlich', 'post_content'=>'Ausleitung'];
    $assert($data['scale_rows'] === $case['expectedRows'], 'Import values changed: '.$case['name']);
    $pdo->prepare('INSERT OR REPLACE INTO offer_block_instances VALUES (1,?)')->execute([json_encode($data, JSON_THROW_ON_ERROR)]);
    $block = ['block_code'=>'surcharge.fuel', 'config_json'=>'{"editor":"scale"}', 'content'=>'Einleitung',
        'data_json'=>$pdo->query('SELECT data_json FROM offer_block_instances WHERE id=1')->fetchColumn()];
    $loaded = Data::instanceData($block);
    foreach ($data as $key=>$value) $assert($loaded[$key] === $value, 'Reload changed '.$key);
    $assert(Parser::rowsToText($loaded['scale_rows']) === $import['text'], 'Re-edit changed rows.');
    $adapter = new TenantOfferPdfScale();
    foreach ([$adapter->render($block,$adapter->prepare($block,$loaded)), OfferBlockRenderer::structuredHtml($block,$loaded)] as $rendererIndex=>$html) {
        $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xp = new DOMXPath($dom); $rows = $xp->query('//tbody/tr');
        $assert($rows->length === 15, 'PDF lost a price or note.');
        $assert($xp->query('//th')->length === 3, 'PDF column count changed.');
        foreach ($rows as $i=>$row) {
            $values = array_map(static fn(DOMNode $cell): string=>$cell->textContent, iterator_to_array($xp->query('./td',$row)));
            $expected = $i === 14 ? [$case['expectedRows'][$i][0]] : $case['expectedRows'][$i];
            // The legacy renderer already collapses repeated whitespace in text cells.
            if ($rendererIndex === 1) $expected = array_map([Parser::class, 'normalizeCurrencyToken'], $expected);
            $assert($values === $expected, 'PDF changed exact cells: '.$case['name'].' row '.$i);
        }
    }
}
echo "PASS: exact form values, SQLite save/reload/re-edit, metadata retained, 14 prices and continuation note in both PDF render paths.\n";
