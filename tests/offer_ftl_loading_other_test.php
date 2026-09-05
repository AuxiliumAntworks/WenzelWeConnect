<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$source = (string)file_get_contents($root.'/public/index.php');
$spotService = (string)file_get_contents($root.'/app/Services/SpotPriceRequestService.php');
$spotRenderer = (string)file_get_contents($root.'/app/Services/SpotPriceRequestRenderer.php');
$module = $source.$spotService.$spotRenderer
    .file_get_contents($root.'/app/Services/OfferFreightSpotService.php')
    .file_get_contents($root.'/app/Views/OfferFreightSpotRenderer.php');
$view = (string)file_get_contents($root.'/app/Views/offers/block-edit.php');

$start = strpos($source, 'function wenzel_ftl_loading_type_normalize');
$end = strpos($source, 'function offer_loading_unit_labels', is_int($start) ? $start : 0);
if ($start === false || $end === false) {
    throw new RuntimeException('FTL loading type helpers could not be located');
}
eval(substr($source, $start, $end - $start));

if (wenzel_ftl_loading_type_normalize('Sonstiges') !== 'other') {
    throw new RuntimeException('FTL loading type "Sonstiges" is not normalized');
}
if (wenzel_ftl_loading_type_normalize('nicht definiert') !== 'define'
    || wenzel_ftl_loading_type_label('define') !== 'nicht definiert') {
    throw new RuntimeException('FTL undefined loading type does not use the requested label');
}
if (wenzel_ftl_loading_type_label('other', 'Beladung per Mitnahmestapler') !== 'Sonstiges: Beladung per Mitnahmestapler') {
    throw new RuntimeException('FTL custom loading description is not included in its label');
}

foreach ([
    'spot_request_ftl_relations[',
    '[loading_type_other]',
    'js-ftl-loading-other',
    "'loading_type_other' =>",
    "wenzel_ftl_loading_type_label((string)(\$row['loading_type'] ?? 'define'), (string)(\$row['loading_type_other'] ?? ''))",
] as $required) {
    if (!str_contains($module, $required)) {
        throw new RuntimeException('FTL custom loading support missing in public flow: '.$required);
    }
}

foreach (['value="other"', '[loading_type_other]', 'js-ftl-loading-other'] as $required) {
    if (!str_contains($view, $required)) {
        throw new RuntimeException('FTL custom loading support missing in offer editor: '.$required);
    }
}

echo "offer FTL custom loading test passed\n";
