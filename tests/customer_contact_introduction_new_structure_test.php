<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/CustomerContactController.php');
$service = file_get_contents($root . '/app/Services/CustomerContactIntroductionService.php');
$view = file_get_contents($root . '/app/Views/customer-contacts/introduction.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($routes, "\$router->get('/admin/customer-contact/introduction', [CustomerContactController::class, 'introduction'], 'customers.view');"), 'GET-Route fehlt.');
$assert(str_contains($routes, "\$router->post('/admin/customer-contact/introduction', [CustomerContactController::class, 'introduction'], 'customers.edit');"), 'POST-Route fehlt.');
$assert(str_contains($controller, '(new CustomerContactIntroductionService())->handle()'), 'Controller verwendet den Service nicht.');
$assert(str_contains($service, "Auth::requirePermission('customers.edit')"), 'Edit-Berechtigung für Versand fehlt.');
$assert(str_contains($service, 'csrf_check();'), 'CSRF-Prüfung fehlt.');
$assert(str_contains($service, "render('customer-contacts/introduction'"), 'Service rendert die View nicht.');
$assert(str_contains($view, 'Vorstellung an Kundenkontakt senden'), 'Vorstellungsformular fehlt.');
$assert(!str_contains($legacy, "if (\$path === '/admin/customer-contact/introduction')"), 'Legacy-Block ist noch vorhanden.');

echo "customer contact introduction new structure test passed\n";
