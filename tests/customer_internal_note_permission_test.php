<?php

declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/public/index.php');
if ($source === false) {
    fwrite(STDERR, "public/index.php could not be read\n");
    exit(1);
}

$routeMarker = "if (\$path === '/admin/offers/customer-internal-note') {";
$nextRouteMarker = "if (\$path === '/admin/offers/customer-search') {";
$routeStart = strpos($source, $routeMarker);
$routeEnd = $routeStart === false ? false : strpos($source, $nextRouteMarker, $routeStart);
if ($routeStart === false || $routeEnd === false) {
    fwrite(STDERR, "customer-internal-note route block could not be isolated\n");
    exit(1);
}

$route = substr($source, $routeStart, $routeEnd - $routeStart);
$loginGuard = strpos($route, 'require_admin();');
$permissionGuard = strpos($route, "Auth::requirePermission('customers.view');");
$responseStart = strpos($route, "header('Content-Type: application/json; charset=utf-8');");
$databaseAccess = strpos($route, 'Database::pdo()');

if ($loginGuard === false || $permissionGuard === false || $responseStart === false || $databaseAccess === false) {
    fwrite(STDERR, "required route guards or route operations are missing\n");
    exit(1);
}
if (!($loginGuard < $permissionGuard && $permissionGuard < $responseStart && $permissionGuard < $databaseAccess)) {
    fwrite(STDERR, "customers.view permission must be checked before response output and database access\n");
    exit(1);
}

fwrite(STDOUT, "customer internal note permission test passed\n");
