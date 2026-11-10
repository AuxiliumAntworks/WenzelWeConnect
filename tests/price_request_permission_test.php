<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$source = file_get_contents($root.'/public/index.php');
$auth = file_get_contents($root.'/app/Auth/Auth.php');
$routeSource = file_get_contents($root.'/app/Http/routes.php');
$controllerSource = file_get_contents($root.'/app/Http/Controller/OfferController.php');
$serviceSource = file_get_contents($root.'/app/Services/OfferPriceRequestService.php');
if ($source === false || $auth === false || $routeSource === false || $controllerSource === false || $serviceSource === false) {
    fwrite(STDERR, "price request permission sources could not be read\n");
    exit(1);
}

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

if (!str_contains($routeSource, "\$router->get('/system/offers/price-requests', [OfferController::class, 'priceRequests'], 'offers.view', tenantReady: true);")) {
    $fail('/system/offers/price-requests must be declaratively protected by offers.view');
}
$methodStart = strpos($controllerSource, 'public function priceRequests(): string');
$methodEnd = $methodStart === false ? false : strpos($controllerSource, "\n    public function ", $methodStart + 1);
$methodBlock = ($methodStart === false || $methodEnd === false) ? '' : substr($controllerSource, $methodStart, $methodEnd - $methodStart);
$login = strpos($methodBlock, '\\require_login();');
$guard = strpos($methodBlock, "Auth::requirePermission('offers.view');");
$database = strpos($methodBlock, 'Database::pdo()');
if ($login === false || $guard === false || $database === false || !($login < $guard && $guard < $database)) {
    $fail('/system/offers/price-requests controller must require offers.view before database access');
}

if (!str_contains($routeSource, "\$router->get('/system/offers/price-requests/create', [OfferController::class, 'priceRequestCreate'], 'offers.edit', tenantReady: true);")) {
    $fail('/system/offers/price-requests/create must be declaratively protected by offers.edit');
}
if (!str_contains($controllerSource, 'public function priceRequestCreate(): void') || !str_contains($controllerSource, '->createPage();')) {
    $fail('/system/offers/price-requests/create must use the price request service');
}

$declarativeRoutes = [
    '/system/offers/price-requests/edit' => ['priceRequestEdit', 'edit', 'offers.edit', ['get']],
    '/system/offers/price-requests/reject' => ['priceRequestReject', 'reject', 'offers.edit', ['get', 'post']],
    '/system/offers/price-requests/show' => ['priceRequestShow', 'show', 'offers.view', ['get']],
    '/system/offers/price-requests/search-for-spot' => ['priceRequestSearchForSpot', 'searchForSpot', 'offers.edit', ['get']],
    '/system/offers/price-requests/create-save' => ['priceRequestCreateSave', 'create', 'offers.edit', ['post']],
    '/system/offers/price-requests/customer-master-address' => ['priceRequestCustomerMasterAddress', 'customerMasterAddress', 'offers.view', ['get']],
    '/system/offers/price-requests/update' => ['priceRequestUpdate', 'update', 'offers.edit', ['post']],
    '/system/offers/price-requests/respond' => ['priceRequestRespond', 'respond', 'offers.edit', ['post']],
    '/system/offers/price-requests/delete' => ['priceRequestDelete', 'delete', 'offers.edit', ['post']],
    '/system/offers/price-requests/apply-to-spot-block' => ['priceRequestApplyToSpotBlock', 'applyToSpotBlock', 'offers.edit', ['post']],
];
foreach ($declarativeRoutes as $route => [$handler, $serviceMethod, $permission, $methods]) {
    foreach ($methods as $httpMethod) {
        // Paket C-II-b2: open in the tenant path behind TenantPriceRequestAccess.
        $declaration = "\$router->".$httpMethod."('".$route."', [OfferController::class, '".$handler."'], '".$permission."', tenantReady: true);";
        if (!str_contains($routeSource, $declaration)) {
            $fail(strtoupper($httpMethod).' '.$route.' must be declaratively protected by '.$permission);
        }
    }
    if (!str_contains($controllerSource, 'public function '.$handler.'(): void')
        || !str_contains($controllerSource, '->'.$serviceMethod.'();')) {
        $fail($route.' must use OfferController::'.$handler);
    }
    $start = strpos($serviceSource, 'public function '.$serviceMethod.'(): void');
    $block = $start === false ? '' : substr($serviceSource, $start, 900);
    $login = strpos($block, 'require_login();');
    $guard = strpos($block, "Auth::requirePermission('".$permission."');");
    $database = strpos($block, 'Database::pdo()');
    if ($login === false || $guard === false || $database === false || !($login < $guard && $guard < $database)) {
        $fail($route.' service must require '.$permission.' before database access');
    }
}

$unlockRoute="\$router->post('/system/offers/price-requests/unlock', [OfferController::class, 'priceRequestUnlock'], 'offers.edit', tenantReady: true);";
if(!str_contains($routeSource,$unlockRoute)||!str_contains($controllerSource,'public function priceRequestUnlock(): void')){$fail('price request unlock must be handled declaratively by OfferController');}
if(str_contains($source,"if (\$path === '/system/offers/price-requests/unlock'")){$fail('price request unlock remains in legacy route dispatch');}

// Fehlende Permission endet zentral mit 403; bei vorhandener Permission kehrt
// die Methode zurück und die oben geprüften Routen laufen normal weiter.
$authMethodStart = strpos($auth, 'public static function requirePermission(string $permission): void');
$method = $authMethodStart === false ? '' : substr($auth, $authMethodStart, 320);
foreach (["if (!self::can(\$permission))", 'http_response_code(403);', "exit('Zugriff verweigert.');"] as $required) {
    if (!str_contains($method, $required)) { $fail('central 403 permission behavior missing: '.$required); }
}

$deleteMarker = 'public function delete(): void';
$deleteStart = strpos($serviceSource, $deleteMarker);
$deleteEnd = $deleteStart === false ? false : strpos($serviceSource, "\n    public function ", $deleteStart + strlen($deleteMarker));
$deleteBlock = ($deleteStart === false || $deleteEnd === false) ? '' : substr($serviceSource, $deleteStart, $deleteEnd - $deleteStart);
if (!str_contains($deleteBlock, 'if (!current_user_is_superadmin())')) {
    $fail('delete route must retain its additional superadmin guard');
}

fwrite(STDOUT, "price request permission tests passed\n");
