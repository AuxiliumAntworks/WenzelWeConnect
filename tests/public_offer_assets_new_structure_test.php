<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$service = (string) file_get_contents($root.'/app/Services/PublicOfferAssetService.php');
$legacy = (string) file_get_contents($root.'/public/index.php');
foreach ([
    "->get('/angebot/contact-photo', [PublicOfferAssetController::class, 'contactPhoto'], Router::PUBLIC)" => $routes,
    "->get('/angebot/download', [PublicOfferAssetController::class, 'download'], Router::PUBLIC)" => $routes,
    "OfferContactAssignmentService::visibleContactByRole((int) \$offer['id'], \$role)" => $service,
    '$storageRoot.DIRECTORY_SEPARATOR' => $service,
    'wenzel_track_offer_public_pdf_access' => $service,
    "header('Content-Type: application/pdf')" => $service,
] as $needle => $haystack) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Missing public offer asset invariant: {$needle}\n");
        exit(1);
    }
}
foreach (['/angebot/contact-photo', '/angebot/download'] as $path) {
    if (str_contains($legacy, "if (\$path === '{$path}')")) {
        fwrite(STDERR, "Legacy public offer asset remains: {$path}\n");
        exit(1);
    }
}
echo "public_offer_assets_new_structure_test: ok\n";
