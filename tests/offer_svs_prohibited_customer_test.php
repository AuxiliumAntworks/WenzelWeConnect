<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_data_bootstrap.php';

use App\Services\OfferBlockDataService;
use App\Services\OfferSvsProhibitedCustomerService as Svs;
use App\Tenancy\TenantOfferPdfScale;
use App\Views\OfferBlockRenderer;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};
$block = ['block_code'=>'surcharge.svs', 'content'=>'Bisheriger Einleittext'];
$standard = [
    'post_content'=>'Bisheriger Ausleittext',
    'scale_headers'=>['Warenwert', 'Tarif'],
    'scale_rows'=>[['bis € 2.500', '€ 2,30']],
    'scale_rows_touched'=>true,
];
$post = ['svs_prohibited_customer_present'=>'1', 'svs_prohibited_customer'=>'1',
    'content'=>$block['content']];
[$content, $saved] = Svs::forSave($block, $standard, $standard, $post);
$assert($content === Svs::TEXT && $saved['scale_rows'] === [] && $saved['scale_rows_touched']
    && $saved['post_content'] === '', 'Aktiver Schalter speichert mehr als den Erklärungstext.');
$assert($saved['svs_standard']['content'] === $block['content']
    && $saved['svs_standard']['scale_rows'] === $standard['scale_rows'], 'Der vorherige Inhalt ging verloren.');
$storedBlock = $block + ['data_json'=>json_encode($saved, JSON_UNESCAPED_UNICODE)];
$storedBlock['content'] = $content;
$data = OfferBlockDataService::instanceData($storedBlock);
[$editorBlock, $editorData] = Svs::editorValues($storedBlock, $data);
$assert($editorBlock['content'] === $block['content'] && $editorData['post_content'] === $standard['post_content']
    && $editorData['scale_rows'] === $standard['scale_rows'], 'Der ursprüngliche Bearbeitungsstand wurde nicht wieder angezeigt.');
$pdfData = (new TenantOfferPdfScale())->prepare($storedBlock, $saved);
$assert((new TenantOfferPdfScale())->render($storedBlock, $pdfData) === '', 'Das Mandanten-PDF enthält weiterhin die Staffel.');
$legacyData = OfferBlockDataService::effectiveInstanceData($storedBlock);
$assert(OfferBlockRenderer::structuredHtml($storedBlock, $legacyData) === ''
    && OfferBlockRenderer::structuredPlain($storedBlock, $legacyData) === '', 'Eine weitere PDF-Ausgabe enthält weiterhin die Staffel.');
[$repeatedContent, $repeated] = Svs::forSave($storedBlock, $saved, $saved, $post);
$assert($repeatedContent === Svs::TEXT && $repeated['svs_standard'] === $saved['svs_standard'], 'Erneutes Speichern änderte den Sicherungsstand.');
[$restoredContent, $restored] = Svs::forSave($storedBlock, $saved, $editorData,
    ['svs_prohibited_customer_present'=>'1', 'content'=>$editorBlock['content']]);
$assert($restoredContent === $block['content'] && $restored['scale_rows'] === $standard['scale_rows']
    && $restored['post_content'] === $standard['post_content'] && !isset($restored['svs_standard']),
    'Das Ausschalten stellt den vorherigen SVS-Inhalt nicht wieder her.');
$other = ['block_code'=>'surcharge.fuel'];
[$otherContent, $otherData] = Svs::forSave($other, [], $standard, $post);
$assert($otherContent === $block['content'] && $otherData === $standard, 'Ein anderer Staffelbaustein wurde verändert.');
echo "SVS-Verbotskunde test passed\n";
