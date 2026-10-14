<?php
declare(strict_types=1);

require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Services\OfferFreightSpotService as Spot;
use App\Services\OfferValidationService;
use App\Views\OfferFreightSpotRenderer as Renderer;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};
$near = static fn(float $actual, float $expected): bool => abs($actual - $expected) < 0.00001;
$labels = ['EUR' => 'Europalette · 120 × 80 cm'];
$_POST = ['spot_quantity' => ['99'], 'spot_price' => ['999']];
$ambientPost = $_POST;
foreach ([[], ['spot_ltl_relations_marker' => '1'], ['spot_ltl_relations' => [['positions' => [['quantity' => '1']]]]]] as $empty) {
    $assert(Spot::rowsFromPost($empty, $labels) === [], 'Empty form must not create a priced position.');
}
$assert(Spot::filterBusinessRows([Spot::emptyRow()]) === [], 'Default row is not business data.');
$assert(Spot::normalizeRows(null) === [] && Spot::normalizeRows([null, 'bad']) === [], 'Malformed stored rows must be ignored.');

$relation = [
    'spot_type' => 'stückgut',
    'sender_stops' => [['country' => 'AT', 'zip' => '8401', 'name' => 'Absender']],
    'recipient_stops' => [['country' => 'DE', 'zip' => '80331'], ['country' => 'DE', 'zip' => '10115']],
    'price_mode' => 'total', 'total_price' => '1.250,50 EUR',
    'weight_mode' => 'total', 'total_weight_kg' => '1.000',
    'adr' => '1', 'aviso' => '1',
    'positions' => [
        ['quantity' => '2', 'loading_unit_code' => 'EUR', 'price' => '999'],
        ['quantity' => '3', 'loading_unit_code' => 'CUSTOM', 'price' => '999'],
    ],
];
// Existing decimal parsing treats a single dot as the decimal separator.
$relation['total_weight_kg'] = '1000';
$rows = Spot::rowsFromPost(['spot_ltl_relations' => [$relation, $relation]], $labels);
$assert(count($rows) === 4 && $rows[0]['spot_type'] === 'piecegut', 'Stückgut relations lost.');
$assert($rows[0]['loading_unit_label'] === $labels['EUR'] && $rows[1]['loading_unit_label'] === 'CUSTOM', 'Catalog snapshot/fallback changed.');
$assert($near(Spot::totalPrice($rows[0]) + Spot::totalPrice($rows[1]), 1250.50), 'Relation price was multiplied or misallocated.');
$assert($rows[0]['weight_kg'] === '400' && $rows[1]['weight_kg'] === '600', 'Relation weight was misallocated.');
$assert($rows[0]['price'] === '250.1' && $rows[0]['adr'] === '1', 'Unit price or flags changed.');
$assert(count($rows[0]['recipient_stops']) === 2, 'Multiple stops were flattened away.');
$groups = Spot::ltlGroups($rows);
$assert(count($groups) === 2 && count($groups[0]['positions']) === 2, 'Duplicated routes must retain their relation identity.');
$assert($groups[0]['total_price'] === '1.250,50 EUR' && $groups[0]['weight_mode'] === 'total', 'Editor round-trip lost settings.');
$assert(Spot::normalizeRows(json_decode(json_encode($rows), true)) === $rows, 'Stored JSON round-trip changed rows.');
$assert($_POST === $ambientPost, 'Parsing changed ambient request data.');

$relation['price_mode'] = 'positions';
$relation['weight_mode'] = 'positions';
$positionRows = Spot::rowsFromPost(['spot_ltl_relations' => [$relation]], $labels);
$assert($positionRows[0]['price'] === '999' && $positionRows[0]['relation_total_price'] === '', 'Position mode ignored.');
$legacy = Spot::rowsFromPost([
    'spot_type' => ['sg'], 'spot_quantity' => ['2,5'],
    'spot_loading_unit_code' => ['EUR'], 'spot_price' => ['85,00 EUR'],
    'spot_sender_zip' => ['8401'], 'spot_recipient_zip' => ['80331'],
], $labels);
$assert($legacy[0]['spot_type'] === 'piecegut' && $near(Spot::totalPrice($legacy[0]), 212.5), 'Legacy flat-form prices changed.');
foreach (['1.250,50 EUR' => 1250.5, 'EUR 85,00' => 85.0, "1'250.50" => 1250.5, 'invalid' => 0.0] as $input => $expected) {
    $assert($near(Spot::priceFloat($input), $expected), 'Decimal parsing failed: '.$input);
}
$assert(Spot::totalPrice(['quantity' => '0', 'unit_price' => '85']) === 85.0, 'Invalid quantity erased an existing price.');

$ftl = ['sender_zip' => '8401', 'recipient_zip' => '80331', 'quantity' => '2', 'price' => '500', 'loading_type' => 'other', 'loading_type_other' => 'Mitnahmestapler'];
$mixedRows = Spot::rowsFromPost([
    'spot_ftl_relations' => [$ftl, $ftl],
    'spot_other_rows' => [['label' => 'Zusatzleistung', 'quantity' => '1', 'price' => '50']],
], $labels);
$assert(count(Spot::ftlRows($mixedRows)) === 2 && count(Spot::otherRows($mixedRows)) === 1, 'FTL/other selection failed.');
$assert($mixedRows[0]['loading_type_other'] === 'Mitnahmestapler', 'Custom loading type lost.');
$assert(OfferValidationService::spotRowComplete($legacy[0]), 'Validation cannot use extracted decimal parsing.');
$assert(!OfferValidationService::spotRowComplete(array_replace($legacy[0], ['price' => 'invalid'])), 'Invalid price passed validation.');

$assert(Spot::pdfPriceSettings(['spot_show_unit_prices_pdf' => 1]) === ['ltl' => true, 'ftl' => true, 'explicit' => false], 'Legacy unit-price visibility changed.');
$assert(Spot::pdfTotalSettings([]) === ['ltl' => true, 'ftl' => true, 'explicit' => false], 'Legacy total prices disappeared.');
$data = [
    'spot_rows' => array_merge(array_slice($rows, 0, 2), array_slice($mixedRows, 0, 2)),
    'spot_pdf_price_settings_v2' => 1, 'spot_show_ltl_unit_prices_pdf' => 1,
    'spot_pdf_total_settings_v1' => 1, 'spot_show_ftl_total_price_pdf' => 1,
    'spot_service_description' => 'Vorher <Text>{{pdf_pagebreak}}Nachher',
];
$html = Renderer::html($data);
$assert(substr_count($html, '>Einzelpreis</th>') === 1, 'LTL/FTL unit-price visibility is not independent.');
$assert(substr_count($html, 'Fracht Komplettladung') === 1, 'Identical consecutive FTL routes must share their PDF header.');
$assert(str_contains($html, 'Gesamtpreis Komplettladung') && !str_contains($html, '1.250,50 EUR'), 'Total visibility ignored.');
$assert(str_contains($html, 'Sonstiges: Mitnahmestapler'), 'FTL custom loading label missing in PDF.');
$assert(strpos($html, 'Vorher &lt;Text&gt;') < strpos($html, '<!--WENZEL_PDF_PAGEBREAK-->') && strpos($html, '<!--WENZEL_PDF_PAGEBREAK-->') < strpos($html, 'Nachher'), 'PDF pagebreak lost surrounding text.');
$plain = Renderer::plain($data);
$assert(str_contains($plain, 'Gesamtpreis Komplettladung: 2.000,00 EUR') && !str_contains($plain, 'Gesamtpreis Stückgut'), 'Plain-text totals changed.');
$assert(!str_contains($plain, 'pdf_pagebreak') && str_contains($plain, 'Nachher'), 'Plain-text pagebreak cleanup failed.');
$assert(Renderer::html([]) === '' && Renderer::plain([]) === '', 'Empty block produced content.');

echo "offer freight spot service test passed\n";
