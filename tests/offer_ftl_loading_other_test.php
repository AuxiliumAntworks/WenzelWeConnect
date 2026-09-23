<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$source = (string)file_get_contents($root.'/public/index.php');
$spotService = (string)file_get_contents($root.'/app/Services/SpotPriceRequestService.php');
$spotRenderer = (string)file_get_contents($root.'/app/Services/SpotPriceRequestRenderer.php');
$module = $source.$spotService.$spotRenderer
    .file_get_contents($root.'/app/Services/OfferFreightSpotService.php')
    .file_get_contents($root.'/app/Views/OfferFreightSpotRenderer.php');

require_once $root.'/app/bootstrap.php';
if (!function_exists('e')) {
    function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('selected')) {
    function selected($value, $expected): string { return $value === $expected ? ' selected' : ''; }
}
$view = (new \App\Views\ViewRenderer())->render('offers/spot/ftl-position', [
    'relationIndex' => 0,
    'positionIndex' => 0,
    'position' => ['loading_type' => 'other', 'loading_type_other' => 'Mitnahmestapler'],
]);

if (\App\Services\FreightLoadingTypeService::normalize('Sonstiges') !== 'other') {
    throw new RuntimeException('FTL loading type "Sonstiges" is not normalized');
}
if (\App\Services\FreightLoadingTypeService::normalize('nicht definiert') !== 'define'
    || \App\Services\FreightLoadingTypeService::label('define') !== 'nicht definiert') {
    throw new RuntimeException('FTL undefined loading type does not use the requested label');
}
if (\App\Services\FreightLoadingTypeService::label('other', 'Beladung per Mitnahmestapler') !== 'Sonstiges: Beladung per Mitnahmestapler') {
    throw new RuntimeException('FTL custom loading description is not included in its label');
}

foreach ([
    'spot_request_ftl_relations[',
    '[loading_type_other]',
    'js-ftl-loading-other',
    "'loading_type_other' =>",
    "\App\Services\FreightLoadingTypeService::label((string)(\$row['loading_type'] ?? 'define'), (string)(\$row['loading_type_other'] ?? ''))",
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
