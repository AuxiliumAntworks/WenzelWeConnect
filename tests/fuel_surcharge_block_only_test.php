<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
$view = file_get_contents($root.'/app/Views/settings/fuel-surcharges.php');
$index = file_get_contents($root.'/public/index.php');
if (!is_string($controller) || !is_string($view) || !is_string($index)) {
    throw new RuntimeException('fuel surcharge sources unavailable');
}

$methodStart = strpos($controller, 'public function surcharges(): void');
$methodEnd = strpos($controller, 'public function tariffCountries(): void', $methodStart ?: 0);
$method = $methodStart !== false && $methodEnd !== false
    ? substr($controller, $methodStart, $methodEnd - $methodStart)
    : '';

foreach (['offer_fuel_surcharge_table', 'save_fuel_surcharges', 'fuel-surcharge-table'] as $removed) {
    if (str_contains($method, $removed) || str_contains($index, 'offer_fuel_surcharge_scale_rows')) {
        throw new RuntimeException('legacy global fuel surcharge dependency remains: '.$removed);
    }
}
foreach (['direkt im Baustein', "code='surcharge.fuel'", 'Baustein pflegen'] as $required) {
    if (!str_contains($view.$controller.$index, $required)) {
        throw new RuntimeException('block-only fuel surcharge behavior missing: '.$required);
    }
}

fwrite(STDOUT, "fuel surcharge block-only test passed\n");
