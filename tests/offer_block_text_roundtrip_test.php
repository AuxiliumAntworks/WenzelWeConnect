<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferBlockDataService as Data;
use App\Services\OfferBlockTextParser as Parser;
use App\Views\OfferBlockRenderer as Renderer;

$same = static function(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) { throw new RuntimeException($message); }
};
$editor = json_encode(['blocks'=>array_map(
    static fn(string $text): array => ['type'=>'paragraph','data'=>['text'=>$text]],
    ['€','1,118','€','1,153','0%','€ 1,154 bis € 1,200 | 2% | Grüße &amp; Süd']
)], JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$block = pdfDocumentTestBlock('surcharge.fuel','Treibstoffzuschlag','scale',[],['content'=>$editor]);
$data = Data::effectiveInstanceData($block);
// A complete five-part fuel row is emitted as soon as its final value arrives.
$expected = [['€ 1,118 bis € 1,153','0%',''],['€ 1,154 bis € 1,200','2%','Grüße & Süd']];
$same($expected, $data['scale_rows'], 'Editor.js instance content no longer supplies historical scale rows.');
$defaults = Data::defaultDataWithEditor(['block_code'=>'surcharge.fuel','default_content'=>$editor], 'scale', []);
$same($expected, $defaults['scale_rows'], 'Library template import diverged from instance import.');
$editingText = Parser::rowsToText(Data::normalizeScaleRowsForOutput($data['scale_rows']));
$saved = $data;
$saved['scale_rows'] = Parser::rowsFromText($editingText);
$saved['scale_rows_touched'] = true;
$stored = $block;
$stored['data_json'] = json_encode($saved, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$loaded = Data::effectiveInstanceData($stored);
$same($expected, $loaded['scale_rows'], 'Editing and JSON persistence changed fuel rows.');
$same(Renderer::structuredHtml($block,$data), Renderer::structuredHtml($stored,$loaded), 'Fuel PDF HTML changed after editing round-trip.');
$same(Renderer::structuredPlain($block,$data), Renderer::structuredPlain($stored,$loaded), 'Fuel plain text changed after editing round-trip.');
$same(false, Renderer::contentShouldRenderInPdf($stored,$loaded), 'Imported Editor.js text would be duplicated before its scale.');

$saved['scale_rows'] = Parser::rowsFromText('');
$stored['data_json'] = json_encode($saved, JSON_THROW_ON_ERROR);
$stored['library_default_data_json'] = json_encode(['scale_rows'=>$expected], JSON_THROW_ON_ERROR);
$empty = Data::effectiveInstanceData($stored);
$same([], $empty['scale_rows'], 'Explicit deletion restored rows from content or library defaults.');
$same('', Renderer::structuredHtml($stored,$empty), 'Deleted scale still rendered a table.');
$ordinaryScale = $stored;
$ordinaryScale['block_code'] = 'custom.scale';
$same(true, Renderer::contentShouldRenderInPdf($ordinaryScale,$empty), 'Clearing ordinary scale rows must retain the separate block content, including historical imports.');

$table = pdfDocumentTestBlock('custom.table','Konditionen','table');
$tableRows = [['Dąbek & Åström','€ 0',''],['Größe <A>','€ 1,20','Österreich']];
$tableData = ['table_headers'=>Parser::headersFromText('Leistung | Preis | Hinweis'), 'table_rows'=>Parser::rowsFromText(Parser::rowsToText($tableRows))];
$table['data_json'] = json_encode($tableData, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$tableLoaded = Data::effectiveInstanceData($table);
$same($tableRows, $tableLoaded['table_rows'], 'Table editor/JSON round-trip lost Unicode, zero or empty cells.');
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">'.Renderer::structuredHtml($table,$tableLoaded), LIBXML_NOERROR|LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$same(6, $xpath->query('//tbody/tr/td')->length, 'PDF table lost empty columns.');
$same('Größe <A>', $xpath->query('//tbody/tr[2]/td[1]')->item(0)->textContent, 'Table display lost escaping or Unicode.');
echo "offer block text roundtrip test passed\n";
