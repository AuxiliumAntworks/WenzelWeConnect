<?php

declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/public/index.php');
if (!is_string($source)) {
    fwrite(STDERR, "public/index.php konnte nicht gelesen werden.\n");
    exit(1);
}

$routeStart = strpos($source, "if (\$path === '/admin/dashboard/monthly-vat-progress')");
$routeEnd = $routeStart === false ? false : strpos($source, "if (RevenueModule::handle(\$path))", $routeStart);
if ($routeStart === false || $routeEnd === false) {
    fwrite(STDERR, "Monthly-VAT-Progress-Route wurde nicht gefunden.\n");
    exit(1);
}
$route = substr($source, $routeStart, $routeEnd - $routeStart);
$loginGuard = strpos($route, 'require_login();');
$superadminGuard = strpos($route, 'if (!current_user_is_superadmin())');
$databaseAccess = strpos($route, '$pdo = Database::pdo();');
$progressAccess = strpos($route, 'MonthlyVatCheckService::progress(');

if ($loginGuard === false || $superadminGuard === false || $databaseAccess === false || $progressAccess === false) {
    fwrite(STDERR, "Erforderliche Guards oder VAT-Datenzugriffe fehlen.\n");
    exit(1);
}
if (!($loginGuard < $superadminGuard && $superadminGuard < $databaseAccess && $databaseAccess < $progressAccess)) {
    fwrite(STDERR, "Superadmin-Guard muss vor jedem Datenbank- und VAT-Datenzugriff liegen.\n");
    exit(1);
}
if (!str_contains($route, "http_response_code(403);") || !str_contains($route, "'error'=>'forbidden'")) {
    fwrite(STDERR, "Unberechtigte Zugriffe müssen eine generische JSON-403-Antwort erhalten.\n");
    exit(1);
}

fwrite(STDOUT, "monthly VAT progress permission test passed\n");
