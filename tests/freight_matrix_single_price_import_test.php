<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixParser as Parser;
use App\Services\ZoneModelService;
function singleAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function singleInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_single_price.tsv'); }
function singlePrices(): array { return [25.0,39.39,46.40,53.58,67.08,74.77]; }
$input = singleInput();
$quantityInput = file_get_contents(__DIR__.'/fixtures/freight_matrix_single_price_quantity.tsv');
$withoutTitle = substr($input, strpos($input, "\n") + 1);
$markdown = implode("\n", array_map(static fn(string $line): string => '| '.implode(' | ', explode("\t", $line)).' |', explode("\n", trim($withoutTitle))));
$markdown = preg_replace('/\n/', "\n| --- | --- | --- | --- | --- | --- |\n", $markdown, 1);
$quoted = implode("\n", array_map(static fn(string $line): string => '"'.str_replace("\t", '"'."\t".'"', $line).'"', explode("\n", trim($input))));
$quantityMarkdown = implode("\n", array_map(static fn(string $line): string => '| '.implode(' | ', explode("\t", $line)).' |', explode("\n", trim($quantityInput))));
foreach ([$input, $quantityInput, $quantityMarkdown, str_replace("\t", ';', $quantityInput), substr($quantityInput, strpos($quantityInput, "\n")+1), $withoutTitle, $markdown, $quoted, str_replace("\t", ';', $input),
    "\xEF\xBB\xBF".str_replace("\n", "\r\n", $input), str_replace("\n", "\n\t\t\n", $input),
    str_replace('€ ', '', $input), str_replace('€ ', "€\xc2\xa0", $input),
    iconv('UTF-8', 'Windows-1252', $input), "Unwichtiger Titel DE 999x999x999 cm 999 kg\n".$withoutTitle] as $variant) {
    $result = Parser::validate($variant);
    singleAssert($result['ok'], implode('; ', $result['errors']));
    singleAssert($result['country_code'] === '' && $result['zone_numbers'] === range(1,6), 'Title affected country or zones differ.');
    singleAssert($result['row_count'] === 1 && $result['price_count'] === 6, 'Wrong matrix dimensions.');
    singleAssert(array_values($result['rows'][0]['prices']) === singlePrices(), 'Price changed or zone shifted.');
    singleAssert($result['rows'][0]['pallet_count'] === 1 && $result['rows'][0]['mode'] === 'FP', 'Not 1 load unit with unit prices.');
    singleAssert($result['rows'][0]['weight_from_kg'] === null && $result['rows'][0]['weight_to_kg'] === null, 'Ignored title became weight tier.');
    singleAssert(!array_intersect(['land','lm','lademittel','hoehe','gewicht','source_title'], array_keys($result['metadata'])), 'Title metadata imported.');
    $context = $result; $context['country_code'] = 'AT';
    $payload = ZoneModelService::payloadFromValidation($context, 'Synthetic origin');
    foreach (['80-85,74-75','23-28,70-73,86-89,90-94','10-15,20-22,30-37,40,43-46,50-52,95-98','38-39,41-42,47,53-57','60-64,48-49,99','65-69'] as $index => $postal) {
        singleAssert($payload['zones'][$index+1]['ranges'] === ZoneModelService::parsePostalCodeCell($postal), 'Wrong PLZ mapping: zone '.($index+1));
    }
    singleAssert(Parser::validate($result['raw']) === $result, 'Repeat parsing changed result.');
}
singleAssert(Parser::validate($input)['rows'][0]['line'] === 10 && Parser::validate($withoutTitle)['rows'][0]['line'] === 9, 'Source line lost.');
foreach ([
    str_replace('1 HP', '2 HP', $quantityInput),
    str_replace('1 HP', '', $quantityInput),
    str_replace('1 HP', '1,5 HP', $quantityInput),
    str_replace("\tPlz 80-85", "1 HP\tPlz 80-85", $quantityInput),
    str_replace('€ 25,00', '', $quantityInput),
    str_replace('Zone 6', 'Zone 5', $input), str_replace('Zone 6', '', $input),
    str_replace('€ 25,00', '', $input), str_replace('€ 25,00', 'unknown 25,00', $input),
    str_replace('€ 25,00', '2EUR5,00', $input), str_replace('€ 25,00', '25,00,99', $input),
    str_replace('PLZ 65-69', '', $input),
    str_replace('€ 74,77', "€ 74,77\t€ 99,99", $input),
    $input."\n€ 1\t€ 2\t€ 3\t€ 4\t€ 5\t€ 6",
    $input."\nPlz 16-19", "Second title\n".$input,
    substr($input, 0, strpos($input, '€ 25,00')),
] as $invalid) { singleAssert(!Parser::validate($invalid)['ok'], 'Invalid/incomplete table accepted.'); }
// Nutzerentscheidung 09.11.2026: an unclear PLZ is free text; then all zones are text zones.
$text = Parser::validate(str_replace('Plz 80-85', 'Plz unknown 80-85', $input));
singleAssert($text['ok'] && $text['schema'] === 'single_price_zones' && !empty($text['metadata']['text_zones']) && !isset($text['metadata']['plz_rows']) && $text['metadata']['zone_labels'][1] === 'Plz unknown 80-85, Plz 74-75', 'Unclear single-price PLZ not free text.');
$text = Parser::validate("\tZone 1\tZone 2\n\tBilla Wr.Neudorf\tSpar Wels\n1 HP\t€ 545,00\t€ 685,00");
singleAssert($text['ok'] && $text['metadata']['zone_labels'] === [1=>'Billa Wr.Neudorf', 2=>'Spar Wels'], 'Single-price text zones rejected: '.implode('; ', $text['errors']));
foreach (['0,00'=>0.0, '-1,50'=>-1.5, '€ 1.450,00'=>1450.0, '€ 1.450'=>1450.0, '€ 1 450,00'=>1450.0] as $raw => $expected) {
    $result = Parser::validate(str_replace('€ 25,00', $raw, $input));
    singleAssert($result['ok'] && $result['rows'][0]['prices'][1] === $expected, 'Numeric price changed.');
}
echo "freight_matrix_single_price_import_test: six unit prices, quantity column, PLZ, ignored title, formats and invalid input passed\n";
