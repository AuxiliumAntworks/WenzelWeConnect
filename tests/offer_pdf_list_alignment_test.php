<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Helpers/helpers.php';
require_once dirname(__DIR__).'/app/Services/OfferTextAlignmentService.php';
require_once dirname(__DIR__).'/app/Views/OfferContentRenderer.php';

use App\Views\OfferContentRenderer as Content;
function listAlignmentAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$document = json_encode(['blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'Normaler Absatz.']],
    ['type'=>'list','data'=>['style'=>'unordered','items'=>[
        'Langer Listenpunkt mit <b>fetter Schrift</b> und einem <a href="https://example.test/">Link</a>.',
        ['content'=>'Übergeordneter Eintrag','items'=>[['content'=>'Verschachtelter Eintrag','items'=>['Dritte Ebene']]]],
        'Letzter Eintrag',
    ]]],
    ['type'=>'checklist','data'=>['items'=>[['text'=>'Checkliste','checked'=>true]]]],
]], JSON_THROW_ON_ERROR);
$raw = editorjs_html($document, ['unordered_list_icon_src'=>'', 'unordered_list_font_size_pt'=>9]);
$priceTable = '<table class="data"><tr><td>Preis</td><td class="pdf-table-numeric" style="text-align:right">€ 123,45</td></tr></table>';
$dom = new DOMDocument(); @$dom->loadHTML($raw); $xp = new DOMXPath($dom);
$icons=[];
foreach ($xp->query('//table[@class="w-icon-list"]/tr/td[1]') as $cell) $icons[]=$dom->saveHTML($cell);
foreach (['left','justify','center','right','invalid'] as $alignment) {
    $html = Content::applyTextAlign($raw.$priceTable, $alignment);
    $dom = new DOMDocument(); @$dom->loadHTML($html); $xp = new DOMXPath($dom);
    $cells = $xp->query('//td[@class="w-icon-list-text"]');
    listAlignmentAssert($cells->length === 6, 'Nested or checklist text cell missing.');
    $expected=$alignment==='invalid'?'left':$alignment;
    foreach ($cells as $cell) {
        listAlignmentAssert(str_contains($cell->getAttribute('style'), 'text-align:'.$expected.';'), 'Missing '.$expected.' alignment on list text.');
        listAlignmentAssert(str_contains($cell->getAttribute('style'), 'padding:0.7mm 0 0.9mm 0;font-size:9.00pt;'), 'List spacing or font changed.');
    }
    $actualIcons=[];
    foreach ($xp->query('//table[@class="w-icon-list"]/tr/td[1]') as $cell) $actualIcons[]=$dom->saveHTML($cell);
    listAlignmentAssert($icons===$actualIcons, 'Icon geometry or markup changed.');
    listAlignmentAssert(str_contains($html,$priceTable), 'Price table alignment changed.');
    listAlignmentAssert(str_contains($html,'Langer Listenpunkt mit fetter Schrift und einem <a href="https://example.test/">Link</a>.'), 'List content lost.');
}
$once=Content::applyTextAlign($raw,'right');
$twice=Content::applyTextAlign($once,'justify');
$dom=new DOMDocument();@$dom->loadHTML($twice);$xp=new DOMXPath($dom);
foreach($xp->query('//td[@class="w-icon-list-text"]') as $cell) {
    listAlignmentAssert(substr_count($cell->getAttribute('style'),'text-align:')===1 && str_contains($cell->getAttribute('style'),'text-align:justify;'), 'Repeated list alignment duplicated or retained old alignment.');
}
listAlignmentAssert(Content::applyTextAlign('','justify')==='', 'Empty input changed.');
listAlignmentAssert(Content::applyTextAlign($priceTable,'justify')===$priceTable, 'Unrelated table modified.');
echo "PASS list alignment: all four alignments, invalid fallback, nested/checklist cells, icons, spacing, inline content and price isolation.\n";
