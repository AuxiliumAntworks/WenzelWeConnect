<?php
declare(strict_types=1);

$source = (string)file_get_contents(dirname(__DIR__).'/public/index.php');
$start = strpos($source, 'function offer_freight_spot_html');
$end = strpos($source, 'function offer_freight_spot_plain', is_int($start) ? $start : 0);
if ($start === false || $end === false) {
    throw new RuntimeException('SPOT PDF renderer could not be located');
}
$renderer = substr($source, $start, $end - $start);
$cleanStart = strpos($source, 'function offer_freight_spot_clean_description_lines');
$cleanEnd = strpos($source, 'function offer_freight_spot_pdf_heading', is_int($cleanStart) ? $cleanStart : 0);
if ($cleanStart === false || $cleanEnd === false) {
    throw new RuntimeException('SPOT PDF description cleaner could not be located');
}
$descriptionCleaner = substr($source, $cleanStart, $cleanEnd - $cleanStart);
$normalizeStart = strpos($source, 'function offer_freight_spot_normalize_rows');
$normalizeEnd = strpos($source, 'function offer_freight_spot_relation_key', is_int($normalizeStart) ? $normalizeStart : 0);
if ($normalizeStart === false || $normalizeEnd === false) {
    throw new RuntimeException('SPOT row normalizer could not be located');
}
$normalizer = substr($source, $normalizeStart, $normalizeEnd - $normalizeStart);

$dimensionRead = strpos($renderer, "\$positionDimensions = trim((string)(\$row['dimensions'] ?? ''));");
$heightOutput = strpos($renderer, "\$weightHeight[] = 'Höhe: '");
$dimensionOutput = strpos($renderer, "\$weightHeight[] = 'Größe: '.\$positionDimensions;");
if ($dimensionRead === false || $heightOutput === false || $dimensionOutput === false) {
    throw new RuntimeException('SPOT PDF dimensions are not rendered in the weight/height column');
}
if ($dimensionOutput <= $heightOutput) {
    throw new RuntimeException('SPOT PDF dimensions must be rendered below weight and height');
}
if (!str_contains($renderer, 'dürfen nicht zusätzlich unter dem Lademittel erscheinen')) {
    throw new RuntimeException('SPOT PDF loading-unit dimension duplication guard missing');
}
if (!str_contains($renderer, "\$showGroupUnitPrice ? '25' : '30'") || !str_contains($renderer, "\$showGroupUnitPrice ? '24' : '28'")) {
    throw new RuntimeException('SPOT PDF loading-unit and weight/height column widths are incorrect');
}
foreach (["\$dimensionsNorm", "\$normalize('Abmessungen: '.\$dimensionsNorm)", "\$normalize('Größe: '.\$dimensionsNorm)", "\$normalize('Maße: '.\$dimensionsNorm)"] as $required) {
    if (!str_contains($descriptionCleaner, $required)) {
        throw new RuntimeException('SPOT PDF dimensions are not removed from description: '.$required);
    }
}
foreach (["\$dimensionValuePattern", "preg_quote(\$dimensions, '/')", "Abmessungen|Größe|Grösse|Maße|Masse"] as $required) {
    if (!str_contains($descriptionCleaner, $required)) {
        throw new RuntimeException('embedded SPOT PDF dimensions are not removed from description: '.$required);
    }
}
foreach (["\$dimensions === ''", "\$legacyDimensions", 'Abmessung(?:en)?'] as $required) {
    if (!str_contains($normalizer, $required)) {
        throw new RuntimeException('legacy description dimensions are not normalized: '.$required);
    }
}
if (!str_contains($descriptionCleaner, 'Auch ohne befülltes dimensions-Feld')) {
    throw new RuntimeException('generic legacy description dimension cleanup missing');
}

if (!function_exists('offer_freight_spot_row_relation_text')) {
    function offer_freight_spot_row_relation_text(array $row): string { return ''; }
}
if (!function_exists('offer_freight_spot_type_label')) {
    function offer_freight_spot_type_label(string $type): string { return 'LTL'; }
}
eval($descriptionCleaner);
$descriptionCases = [
    ['description'=>"Hinweis\nAbmessungen: 120 × 80 cm", 'dimensions'=>'', 'expected'=>['Hinweis']],
    ['description'=>'Hinweis; Größe 120 x 80 cm', 'dimensions'=>'120 × 80 cm', 'expected'=>['Hinweis']],
    ['description'=>'Maße: 120*80 cm', 'dimensions'=>'', 'expected'=>[]],
    ['description'=>'Hinweis; Abmessungen (L×B×H): 120 × 80 × 160 cm', 'dimensions'=>'120 × 80 × 160 cm', 'expected'=>['Hinweis']],
    ['description'=>'Abmessungen L x B x H: 1200 x 800 x 1600 mm', 'dimensions'=>'', 'expected'=>[]],
];
foreach ($descriptionCases as $case) {
    $actual = offer_freight_spot_clean_description_lines($case);
    if ($actual !== $case['expected']) {
        throw new RuntimeException('SPOT PDF description still contains dimensions: '.json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

echo "offer freight SPOT PDF dimension position test passed\n";
