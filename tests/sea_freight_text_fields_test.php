<?php
declare(strict_types=1);

require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function page_start(...$args): void {}
function page_end(): void {}
function alert_saved(): void {}

$automaticIntroTemplateApplied = 0;
$offerId = 1; $blockInstanceId = 1; $prevId = 0; $nextId = 0;
$isFreightBlock = false; $isCoverCustomerBlock = false; $sentEditOverride = false;
$offerCustomerIdForBlock = 1; $editorKind = 'sea_freight';
$block = ['id'=>1, 'block_id'=>0, 'title'=>'Seefracht', 'library_name'=>'Seefracht',
    'group_name'=>'Seefracht', 'group_code'=>'sea_freight', 'block_code'=>'sea.freight',
    'content'=>'Einleitung <b>Österreich & Meer</b>', 'edit_status'=>'open'];
$blockData = ['sea_freight'=>App\Services\SeaFreightOfferService::emptyData(),
    'post_content'=>'Ausleitung <i>Danke & Grüße</i>'];
$seaOfferValidUntil = ''; $seaCostDefinitions = [];
$textTemplates = []; $globalVariables = []; $positionParts = ['Seefracht'];
ob_start();
require __DIR__.'/../app/Views/offers/block-edit.php';
$html = ob_get_clean();
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
$xpath = new DOMXPath($dom);
foreach (['content'=>$block['content'], 'post_content'=>$blockData['post_content']] as $name=>$value) {
    $fields = $xpath->query('//*[@name="'.$name.'"]');
    if ($fields->length !== 1 || $fields[0]->nodeName !== 'textarea'
        || $fields[0]->textContent !== $value
        || !str_contains($fields[0]->getAttribute('class'), 'uk-textarea')
        || $fields[0]->getAttribute('data-editorjs') === 'off') {
        throw new RuntimeException('Editable rich-text field missing or value changed: '.$name);
    }
}
$section = $xpath->query('//details[@data-block-details="additional-texts"]');
if ($section->length !== 1 || $section[0]->hasAttribute('open')
    || $xpath->query('.//textarea[@name="content" or @name="post_content"]', $section[0])->length !== 2
    || !str_contains($section[0]->textContent, 'Zusatzinformationen')) {
    throw new RuntimeException('Both sea freight editors must share the collapsed additional information section.');
}
if (!App\Views\OfferBlockRenderer::contentShouldRenderInPdf($block, $blockData)) {
    throw new RuntimeException('Sea freight intro must remain visible in PDF output.');
}
echo "sea_freight_text_fields_test: OK\n";
