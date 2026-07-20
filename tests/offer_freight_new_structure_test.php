<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
$legacy = file_get_contents($root.'/public/index.php');
$saveService = file_get_contents($root.'/app/Services/OfferFreightSaveService.php');
$view = file_get_contents($root.'/app/Views/offers/freight.php');

foreach ([$controller, $legacy, $saveService, $view] as $source) {
    if (!is_string($source)) {
        throw new RuntimeException('offer freight structure source unavailable');
    }
}
if (str_contains($legacy, 'function wenzel_offer_freight_dispatch')) {
    throw new RuntimeException('legacy offer freight dispatcher must be removed');
}
if (!str_contains($controller, 'public function freight(): void')
    || !str_contains($controller, "render('offers/freight'")
    || !str_contains($controller, 'new \\App\\Services\\OfferFreightSaveService()')) {
    throw new RuntimeException('offer freight controller orchestration missing');
}
if (!str_contains($controller, 'csrf_check();')) {
    throw new RuntimeException('offer freight POST orchestration must enforce CSRF');
}
if (!str_contains($saveService, 'final class OfferFreightSaveService')
    || !str_contains($view, "page_start('Frachtkosten erfassen'")) {
    throw new RuntimeException('offer freight service/view split incomplete');
}

echo "offer freight new structure test passed\n";
