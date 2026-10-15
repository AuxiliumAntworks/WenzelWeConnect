<?php
declare(strict_types=1);

require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Services\OfferPdfCoverLayout;
use App\Services\OfferPdfTemplateSettings;
use App\Views\OfferBlockRenderer;
use App\Views\OfferFreightSpotRenderer;

$rows = [
    ['spot_type'=>'ltl', 'quantity'=>'1', 'loading_unit_label'=>'Einwegpalette', 'weight_kg'=>'185', 'dimensions'=>'120x80x174'],
    ['spot_type'=>'ltl', 'quantity'=>'1', 'loading_unit_label'=>'Einwegpalette', 'weight_kg'=>'187', 'dimensions'=>'120x80x174'],
    ['spot_type'=>'ltl', 'quantity'=>'1', 'loading_unit_label'=>'Einwegpalette', 'weight_kg'=>'183', 'dimensions'=>'120x80x190'],
];
$data = ['spot_rows'=>$rows];
$layout = OfferPdfCoverLayout::values(['colli_layout'=>'compact']);
$stand=['content'=>['offer'=>['template_id'=>12]],'catalogs'=>['template'=>[12=>['pdf_cover_layout_json'=>json_encode(['colli_layout'=>'compact'])]]]];
if (OfferPdfCoverLayout::fromStand($stand)['colli_layout'] !== 'compact') {
    throw new RuntimeException('Captured PDF template lost its Colli layout.');
}
$baseTemplate=['id'=>12,'pdf_cover_intro_mode'=>'inherit','pdf_cover_layout_json'=>json_encode(['colli_layout'=>'legacy'])];
if (OfferPdfTemplateSettings::revision($baseTemplate) === OfferPdfTemplateSettings::revision(array_replace($baseTemplate,['pdf_cover_layout_json'=>json_encode(['colli_layout'=>'compact'])]))) {
    throw new RuntimeException('The signed template revision ignores the Colli layout.');
}
$block = ['code'=>'freight.spot', 'block_code'=>'freight.spot'];
$legacy = OfferFreightSpotRenderer::html($data);
$compact = OfferFreightSpotRenderer::html($data, null, $layout['colli_layout']);
if (!str_contains($compact, 'Gewicht: 185 kg · Größe: 120x80x174')
    || str_contains($compact, 'Gewicht: 185 kg<br>Größe:')
    || !str_contains($compact, 'padding-top:0.7mm;padding-bottom:0.7mm;')) {
    throw new RuntimeException('Compact Colli rows lost their inline facts or compact spacing.');
}
if (!str_contains($legacy, "Gewicht: 185 kg<br />\nGröße: 120x80x174")
    || str_contains($legacy, 'padding-top:0.7mm;padding-bottom:0.7mm;')) {
    throw new RuntimeException('Legacy Colli rows changed.');
}
if (OfferBlockRenderer::structuredHtml($block, $data, $layout) !== $compact) {
    throw new RuntimeException('PDF template layout was not passed to the freight block.');
}
if (OfferBlockRenderer::structuredHtml($block, $data) !== $legacy) {
    throw new RuntimeException('A freight block without template setting changed.');
}
$priced=OfferFreightSpotRenderer::html($data+['spot_show_unit_prices_pdf'=>true],null,'compact');
if (!str_contains($priced,'width:10%;border-bottom:0.35mm') || !str_contains($priced,'>Anzahl</th>')) {
    throw new RuntimeException('The compact priced table no longer reserves enough room for Anzahl.');
}
$summaryData=['spot_rows'=>[array_replace($rows[0],['price'=>'125,00'])]];
$compactSummary=OfferFreightSpotRenderer::html($summaryData,null,'compact');
$legacySummary=OfferFreightSpotRenderer::html($summaryData,null,'legacy');
if (!str_contains($compactSummary,'Gewicht / Abmessungen')
    || str_contains($compactSummary,'Gewicht / Höhe')
    || str_contains($compactSummary,'Stückgut / Teilladung')
    || !str_contains($compactSummary,'125,00 EUR')) {
    throw new RuntimeException('Daily Colli header or LTL total did not match the requested PDF layout.');
}
if (!str_contains($legacySummary,'Gewicht / Höhe') || !str_contains($legacySummary,'Stückgut / Teilladung')) {
    throw new RuntimeException('Existing annual/legacy PDF labels changed.');
}
foreach ([
    ['price_up_to_quantity'=>'1','quantity'=>'3'],
    ['relation_weight_mode'=>'total','relation_total_weight_kg'=>'555'],
] as $variation) {
    $variationHtml=OfferFreightSpotRenderer::html(['spot_rows'=>[array_replace($summaryData['spot_rows'][0],$variation)]],null,'compact');
    if (str_contains($variationHtml,'Stückgut / Teilladung') || !str_contains($variationHtml,'Gesamtpreis')) {
        throw new RuntimeException('A compact summary variant retained the redundant LTL label or lost its price.');
    }
}
foreach (['185', '187', '183'] as $weight) {
    if (substr_count($compact, 'Gewicht: '.$weight.' kg') !== 1) throw new RuntimeException('A Colli weight was lost or duplicated.');
}
$pdfId=12;
$pdfTemplate=['pdf_layout_key'=>'daily','pdf_cover_layout_json'=>json_encode(['colli_layout'=>'compact'])];
ob_start();
require __DIR__.'/../app/Views/settings/cover-layout-fields.php';
$dailySettings=ob_get_clean();
if (!str_contains($dailySettings,'name="cover[colli_layout]"') || !str_contains($dailySettings,'value="compact" selected')) {
    throw new RuntimeException('Daily template settings do not expose the saved compact choice.');
}
$pdfTemplate['pdf_layout_key']='annual';
ob_start();
require __DIR__.'/../app/Views/settings/cover-layout-fields.php';
$annualSettings=ob_get_clean();
if (str_contains($annualSettings,'name="cover[colli_layout]"')) {
    throw new RuntimeException('The annual template unexpectedly exposes the Colli choice.');
}
echo "daily Colli PDF layout test passed\n";
