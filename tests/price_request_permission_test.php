<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$source = file_get_contents($root.'/public/index.php');
$auth = file_get_contents($root.'/app/Auth/Auth.php');
if ($source === false || $auth === false) {
    fwrite(STDERR, "price request permission sources could not be read\n");
    exit(1);
}

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$routes = [
    '/admin/offers/price-requests/customer-master-address'=>'offers.view',
    '/admin/offers/price-requests/create'=>'offers.edit',
    '/admin/offers/price-requests/create-save'=>'offers.edit',
    '/admin/offers/price-requests'=>'offers.view',
    '/admin/offers/price-requests/edit'=>'offers.edit',
    '/admin/offers/price-requests/update'=>'offers.edit',
    '/admin/offers/price-requests/delete'=>'offers.edit',
    '/admin/offers/price-requests/reject'=>'offers.edit',
    '/admin/offers/price-requests/unlock'=>'offers.edit',
    '/admin/offers/price-requests/show'=>'offers.view',
    '/admin/offers/price-requests/respond'=>'offers.edit',
    '/admin/offers/price-requests/search-for-spot'=>'offers.edit',
    '/admin/offers/price-requests/apply-to-spot-block'=>'offers.edit',
];

foreach ($routes as $route => $permission) {
    $marker = "if (\$path === '".$route."'";
    $start = strpos($source, $marker);
    $end = $start === false ? false : strpos($source, "\nif (\$path === ", $start + strlen($marker));
    if ($start === false || $end === false) { $fail('route block not found: '.$route); }

    $block = substr($source, $start, $end - $start);
    $login = strpos($block, 'require_login();');
    $guard = strpos($block, "Auth::requirePermission('".$permission."');");
    $database = strpos($block, 'Database::pdo()');
    if ($login === false || $guard === false || $database === false || !($login < $guard && $guard < $database)) {
        $fail($route.' must require '.$permission.' before database access');
    }
}

// Fehlende Permission endet zentral mit 403; bei vorhandener Permission kehrt
// die Methode zurück und die oben geprüften Routen laufen normal weiter.
$methodStart = strpos($auth, 'public static function requirePermission(string $permission): void');
$method = $methodStart === false ? '' : substr($auth, $methodStart, 320);
foreach (["if (!self::can(\$permission))", 'http_response_code(403);', "exit('Zugriff verweigert.');"] as $required) {
    if (!str_contains($method, $required)) { $fail('central 403 permission behavior missing: '.$required); }
}

$deleteMarker = "if (\$path === '/admin/offers/price-requests/delete'";
$deleteStart = strpos($source, $deleteMarker);
$deleteEnd = $deleteStart === false ? false : strpos($source, "\nif (\$path === ", $deleteStart + strlen($deleteMarker));
$deleteBlock = ($deleteStart === false || $deleteEnd === false) ? '' : substr($source, $deleteStart, $deleteEnd - $deleteStart);
if (!str_contains($deleteBlock, 'if (!current_user_is_superadmin())')) {
    $fail('delete route must retain its additional superadmin guard');
}

fwrite(STDOUT, "price request permission tests passed\n");
