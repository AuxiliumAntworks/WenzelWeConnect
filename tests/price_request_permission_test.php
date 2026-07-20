<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$source = file_get_contents($root.'/public/index.php');
$auth = file_get_contents($root.'/app/Auth/Auth.php');
$routeSource = file_get_contents($root.'/app/Http/routes.php');
$controllerSource = file_get_contents($root.'/app/Http/Controller/OfferController.php');
if ($source === false || $auth === false || $routeSource === false || $controllerSource === false) {
    fwrite(STDERR, "price request permission sources could not be read\n");
    exit(1);
}

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

if (!str_contains($routeSource, "\$router->get('/admin/offers/price-requests', [OfferController::class, 'priceRequests'], 'offers.view');")) {
    $fail('/admin/offers/price-requests must be declaratively protected by offers.view');
}
$methodStart = strpos($controllerSource, 'public function priceRequests(): string');
$methodEnd = $methodStart === false ? false : strpos($controllerSource, "\n    public function ", $methodStart + 1);
$methodBlock = ($methodStart === false || $methodEnd === false) ? '' : substr($controllerSource, $methodStart, $methodEnd - $methodStart);
$login = strpos($methodBlock, '\\require_login();');
$guard = strpos($methodBlock, "Auth::requirePermission('offers.view');");
$database = strpos($methodBlock, 'Database::pdo()');
if ($login === false || $guard === false || $database === false || !($login < $guard && $guard < $database)) {
    $fail('/admin/offers/price-requests controller must require offers.view before database access');
}

if (!str_contains($routeSource, "\$router->get('/admin/offers/price-requests/create', [OfferController::class, 'priceRequestCreate'], 'offers.edit');")) {
    $fail('/admin/offers/price-requests/create must be declaratively protected by offers.edit');
}
if (!str_contains($controllerSource, 'public function priceRequestCreate(): void') || !str_contains($controllerSource, '\\wenzel_spot_price_request_create_page_dispatch();')) {
    $fail('/admin/offers/price-requests/create must use the controller dispatch method');
}

$declarativeRoutes = [
    '/admin/offers/price-requests/edit' => ['priceRequestEdit', 'wenzel_offer_price_request_edit_dispatch', 'offers.edit', ['get']],
    '/admin/offers/price-requests/reject' => ['priceRequestReject', 'wenzel_offer_price_request_reject_dispatch', 'offers.edit', ['get', 'post']],
    '/admin/offers/price-requests/show' => ['priceRequestShow', 'wenzel_offer_price_request_show_dispatch', 'offers.view', ['get']],
    '/admin/offers/price-requests/search-for-spot' => ['priceRequestSearchForSpot', 'wenzel_offer_price_request_search_for_spot_dispatch', 'offers.edit', ['get']],
    '/admin/offers/price-requests/create-save' => ['priceRequestCreateSave', 'wenzel_offer_price_request_create_save_dispatch', 'offers.edit', ['post']],
    '/admin/offers/price-requests/customer-master-address' => ['priceRequestCustomerMasterAddress', 'wenzel_offer_price_request_customer_master_address_dispatch', 'offers.view', ['get']],
    '/admin/offers/price-requests/update' => ['priceRequestUpdate', 'wenzel_offer_price_request_update_dispatch', 'offers.edit', ['post']],
    '/admin/offers/price-requests/respond' => ['priceRequestRespond', 'wenzel_offer_price_request_respond_dispatch', 'offers.edit', ['post']],
    '/admin/offers/price-requests/delete' => ['priceRequestDelete', 'wenzel_offer_price_request_delete_dispatch', 'offers.edit', ['post']],
    '/admin/offers/price-requests/apply-to-spot-block' => ['priceRequestApplyToSpotBlock', 'wenzel_offer_price_request_apply_to_spot_block_dispatch', 'offers.edit', ['post']],
];
foreach ($declarativeRoutes as $route => [$handler, $dispatchFunction, $permission, $methods]) {
    foreach ($methods as $httpMethod) {
        $declaration = "\$router->".$httpMethod."('".$route."', [OfferController::class, '".$handler."'], '".$permission."');";
        if (!str_contains($routeSource, $declaration)) {
            $fail(strtoupper($httpMethod).' '.$route.' must be declaratively protected by '.$permission);
        }
    }
    if (!str_contains($controllerSource, 'public function '.$handler.'(): void')
        || !str_contains($controllerSource, '\\'.$dispatchFunction.'();')) {
        $fail($route.' must use OfferController::'.$handler);
    }
    $start = strpos($source, 'function '.$dispatchFunction.'(): void');
    $block = $start === false ? '' : substr($source, $start, 700);
    $login = strpos($block, 'require_login();');
    $guard = strpos($block, "Auth::requirePermission('".$permission."');");
    $database = strpos($block, 'Database::pdo()');
    if ($login === false || $guard === false || $database === false || !($login < $guard && $guard < $database)) {
        $fail($route.' dispatch must require '.$permission.' before database access');
    }
}

$unlockRoute="\$router->post('/admin/offers/price-requests/unlock', [OfferController::class, 'priceRequestUnlock'], 'offers.edit');";
if(!str_contains($routeSource,$unlockRoute)||!str_contains($controllerSource,'public function priceRequestUnlock(): void')){$fail('price request unlock must be handled declaratively by OfferController');}
if(str_contains($source,"if (\$path === '/admin/offers/price-requests/unlock'")){$fail('price request unlock remains in legacy route dispatch');}

// Fehlende Permission endet zentral mit 403; bei vorhandener Permission kehrt
// die Methode zurück und die oben geprüften Routen laufen normal weiter.
$authMethodStart = strpos($auth, 'public static function requirePermission(string $permission): void');
$method = $authMethodStart === false ? '' : substr($auth, $authMethodStart, 320);
foreach (["if (!self::can(\$permission))", 'http_response_code(403);', "exit('Zugriff verweigert.');"] as $required) {
    if (!str_contains($method, $required)) { $fail('central 403 permission behavior missing: '.$required); }
}

$deleteMarker = 'function wenzel_offer_price_request_delete_dispatch(): void';
$deleteStart = strpos($source, $deleteMarker);
$deleteEnd = $deleteStart === false ? false : strpos($source, "\nfunction ", $deleteStart + strlen($deleteMarker));
$deleteBlock = ($deleteStart === false || $deleteEnd === false) ? '' : substr($source, $deleteStart, $deleteEnd - $deleteStart);
if (!str_contains($deleteBlock, 'if (!current_user_is_superadmin())')) {
    $fail('delete route must retain its additional superadmin guard');
}

fwrite(STDOUT, "price request permission tests passed\n");
