<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/CustomerController.php');
$service = file_get_contents($root . '/app/Services/CustomerLookupService.php');
$view = file_get_contents($root . '/app/Views/customers/open-by-phone.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($routes, "\$router->get('/system/customers/open-by-phone', [CustomerController::class, 'openByPhone'], 'customers.view', true);"), 'Telefonroute fehlt.');
$assert(str_contains($routes, "\$router->get('/system/customers/search', [CustomerController::class, 'search'], 'customers.view', true);"), 'Suchroute fehlt.');
$assert(str_contains($controller, '(new CustomerLookupService())->openByPhone()'), 'Telefoncontroller verwendet den Service nicht.');
$assert(str_contains($controller, '(new CustomerLookupService())->search()'), 'Suchcontroller verwendet den Service nicht.');
$assert(str_contains($service, "render('customers/open-by-phone'"), 'Telefonservice rendert die View nicht.');
$assert(str_contains($view, 'Trefferqualität'), 'Telefonansicht fehlt.');
$assert(!str_contains($legacy, "if (\$path === '/system/customers/open-by-phone')"), 'Legacy-Telefonroute ist noch vorhanden.');
$assert(!str_contains($legacy, "if (\$path === '/system/customers/search')"), 'Legacy-Suchroute ist noch vorhanden.');

echo "customer lookup new structure test passed\n";
