<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixParser as Parser;
use App\Services\ZoneModelService;
function euroAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function euroInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_europallet.tsv'); }
function euro1100Input(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_europallet_1100.tsv'); }
function euro1100Prices(): array {
    return [[43.45,45.88,54.43,65.95,82.45,94.82],[35.83,41.61,50.22,59.82,74.77,89.73],
        [31.36,41.49,44.19,59.65,74.56,89.47],[26.88,39.49,42.21,56.76,70.95,85.14],
        [22.54,39.45,41.87,56.70,70.88,85.05],[20.70,33.90,39.54,48.73,60.91,73.09]];
}
function euroPrices(): array {
    return [[41.06,43.36,51.43,62.33,77.90,89.60],[33.87,39.33,48.58,56.53,70.67,84.79],
        [29.63,39.21,41.76,56.37,70.46,84.55],[25.40,37.32,39.89,53.64,67.05,80.46],
        [21.30,37.27,39.56,53.59,66.98,80.37],[19.56,32.03,37.36,46.04,57.56,69.07]];
}
$input = euroInput();
$mergedMarkdown = file_get_contents(__DIR__.'/fixtures/freight_matrix_europallet_merged.md');
$mergedLines = array_values(array_filter(explode("\n", trim($mergedMarkdown)), static fn(string $line): bool => !str_contains($line, '---')));
$mergedTab = implode("\n", array_map(static fn(string $line): string => implode("\t", array_map('trim', explode('|', substr($line, 1, -1)))), $mergedLines));
$quoted = implode("\n", array_map(static fn(string $line): string => '"'.str_replace("\t", '"'."\t".'"', $line).'"', explode("\n", trim($input))));
foreach ([$input, $quoted, $mergedMarkdown, $mergedTab, str_replace("\t", ';', $mergedTab), str_replace("\t", ';', $input), "\xEF\xBB\xBF".str_replace("\n", "\r\n", $input),
    str_replace("\n", "\n\t\t\t\n", $input), str_replace('€ ', '', $input),
    str_replace('€ ', "€\xc2\xa0", $input), iconv('UTF-8', 'Windows-1252', $input)] as $variant) {
    $result = Parser::validate($variant);
    euroAssert($result['ok'], implode('; ', $result['errors']));
    euroAssert($result['country_code'] === 'AT' && $result['zone_numbers'] === range(1,6), 'Country/zones differ.');
    euroAssert($result['row_count'] === 6 && $result['price_count'] === 36, 'Matrix dimensions differ.');
    euroAssert($result['metadata']['gewicht'] === '600 kg pro Palette' && $result['metadata']['hoehe'] === '200', 'Source limits lost.');
    foreach ($result['rows'] as $index => $row) {
        euroAssert($row['pallet_count'] === $index+1 && $row['mode'] === 'FP', 'Pallet count/mode differ.');
        euroAssert(array_values($row['prices']) === euroPrices()[$index], 'Price changed/divided or zone shifted.');
        euroAssert($row['weight_from_kg'] === null && $row['weight_to_kg'] === null, 'Pallet weight became shipment weight tier.');
    }
    $payload = ZoneModelService::payloadFromValidation($result, 'Synthetic origin');
    foreach (['80-85,74-75','23-28,70-73,86-89,90-94','10-15,20-22,30-37,40,43-46,50-52,95-98','38-39,41-42,47,53-57','60-64,48-49,99','65-69'] as $index => $postal) {
        euroAssert($payload['zones'][$index+1]['ranges'] === ZoneModelService::parsePostalCodeCell($postal), 'Wrong PLZ mapping: zone '.($index+1));
    }
    euroAssert(Parser::validate($result['raw']) === $result, 'Repeat import changed prices.');
}
euroAssert(Parser::validate($input)['rows'][0]['line'] === 10, 'Source row number lost.');
foreach ([
    str_replace('Zone 6', 'Zone 5', $input), str_replace('Zone 6', '', $input),
    str_replace("2\tPal.", "1\tPal.", $input), str_replace("2\tPal.", "2.5\tPal.", $input),
    str_replace('Pal.', 'kg', $input), str_replace('€ 41,06', '', $input),
    str_replace('€ 41,06', 'unknown 41,06', $input), str_replace('€ 41,06', '41,06,99', $input), str_replace('€ 41,06', '4EUR1,06', $input),
    str_replace('PLZ 65-69', '', $input),
    str_replace('Paletten Tarif AT', 'Paletten Tarif', $input),
    str_replace("\t\tZone 1", "\tZone 1", $input),
    str_replace('€ 41,06', '€ 1e3', $mergedTab),
    str_replace('Zone 6', 'Zone 7', str_replace('Zone 5', '', $mergedTab)),
    $input."\n7\tPal.\t1\t2\t3\t4\t5\t6\t99",
    $input."\n\t\tPlz 16-19",
] as $invalid) { euroAssert(!Parser::validate($invalid)['ok'], 'Invalid/ambiguous matrix accepted.'); }
// Nutzerentscheidung 09.11.2026: an unclear PLZ is free text; then all zones are text zones.
foreach ([str_replace('Plz 80-85', 'Plz unknown 80-85', $input), str_replace('Plz 80-85', 'not a postal code', $mergedTab)] as $text) {
    $result = Parser::validate($text);
    euroAssert($result['ok'] && !empty($result['metadata']['text_zones']) && !isset($result['metadata']['plz_rows']) && count($result['metadata']['zone_labels']) === 6, 'Unclear Europallet PLZ not free text: '.implode('; ', $result['errors']));
}
$zero = Parser::validate(str_replace('€ 41,06', '€ 0,00', $input));
euroAssert($zero['ok'] && $zero['rows'][0]['prices'][1] === 0.0, 'Zero price lost.');
echo "freight_matrix_europallet_import_test: 36 prices, all postal ranges, formats and invalid input passed\n";
foreach (['€ 1.450,00'=>1450.0, '€ 1.450'=>1450.0, '€ 1 450,00'=>1450.0, '-1,50'=>-1.5] as $money => $expected) {
    $result = Parser::validate(str_replace('€ 41,06', $money, $input));
    euroAssert($result['ok'] && $result['rows'][0]['prices'][1] === $expected, 'Thousands/negative price changed: '.$money.' '.json_encode([$result['errors'], $result['rows'][0]['prices'] ?? []]));
}

// Exact 1100 kg user paste: PLZ starts in column 2, prices in column 3.
$input1100 = euro1100Input();
$lines1100 = explode("\n", rtrim($input1100, "\n"));
$quoted1100 = implode("\n", array_map(static fn(string $line): string => '"'.str_replace("\t", '"'."\t".'"', $line).'"', $lines1100));
$markdown1100 = implode("\n", array_map(static fn(string $line): string => '|'.str_replace("\t", '|', $line).'|', $lines1100));
$short1100 = implode("\n", array_map('rtrim', $lines1100));
foreach ([$input1100, $quoted1100, $markdown1100, $short1100, str_replace("\t", ';', $input1100),
    "\xEF\xBB\xBF".str_replace("\n", "\r\n", $input1100), str_replace('€ ', "€\xc2\xa0", $input1100),
    iconv('UTF-8', 'Windows-1252', $input1100)] as $variant) {
    $result = Parser::validate($variant);
    euroAssert($result['ok'], implode('; ', $result['errors']));
    euroAssert($result['country_code'] === 'AT' && $result['zone_numbers'] === range(1,6), '1100 kg country/zones differ.');
    euroAssert($result['row_count'] === 6 && $result['price_count'] === 36, '1100 kg matrix dimensions differ.');
    euroAssert($result['metadata']['gewicht'] === '1100 kg pro Palette', '1100 kg source limit lost.');
    foreach ($result['rows'] as $index => $row) {
        euroAssert(array_values($row['prices']) === euro1100Prices()[$index], '1100 kg price shifted or divided.');
        euroAssert($row['pallet_count'] === $index+1 && $row['mode'] === 'FP', '1100 kg count/mode differs.');
        euroAssert($row['weight_from_kg'] === null && $row['weight_to_kg'] === null, '1100 kg became a shipment tier.');
    }
    $payload = ZoneModelService::payloadFromValidation($result, 'Synthetic origin');
    euroAssert($payload['zones'] === ZoneModelService::payloadFromValidation(Parser::validate(euroInput()), 'Synthetic origin')['zones'], '1100 kg postal zones shifted.');
    euroAssert(Parser::validate($result['raw']) === $result, '1100 kg repeat import differs.');
}
foreach ([
    str_replace('PLZ 65-69', '', $input1100),
    str_replace("\tPlz 80-85", "unexpected\tPlz 80-85", $input1100),
    str_replace('PLZ 65-69', "PLZ 65-69\tPLZ 16-19", $input1100),
    str_replace('€ 43,45', '', $input1100),
    str_replace('Zone 6', 'Zone 5', $input1100),
    $input1100."7\tPal.\t1\t2\t3\t4\t5\t6\t99",
] as $invalid) { euroAssert(!Parser::validate($invalid)['ok'], 'Invalid 1100 kg matrix accepted.'); }
$result = Parser::validate(str_replace('Plz 80-85', 'Plz invalid', $input1100));
euroAssert($result['ok'] && !empty($result['metadata']['text_zones']) && str_contains(implode('|', $result['metadata']['zone_labels']), 'Plz invalid'), '1100 kg unclear PLZ not free text.');
echo "freight_matrix_europallet_import_test: 1100 kg paste, 36 unit prices and all postal mappings passed\n";
