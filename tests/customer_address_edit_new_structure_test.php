<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/CustomerAddressController.php');
$service = file_get_contents($root . '/app/Services/CustomerAddressEditService.php');
$view = file_get_contents($root . '/app/Views/customer-addresses/edit.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($routes, "\$router->get('/system/customer-address/edit', [CustomerAddressController::class, 'edit'], 'customers.edit', true);"), 'GET-Route fehlt.');
$assert(str_contains($routes, "\$router->post('/system/customer-address/edit', [CustomerAddressController::class, 'edit'], 'customers.edit', true);"), 'POST-Route fehlt.');
$assert(str_contains($controller, '(new CustomerAddressEditService())->handle()'), 'Controller verwendet den Service nicht.');
$assert(str_contains($service, 'csrf_check();'), 'CSRF-Prüfung fehlt.');
$assert(str_contains($service, "lastInsertIdForTable('customer_addresses')"), 'Audit-sichere Adress-ID-Ermittlung fehlt.');
$assert(!str_contains($service, 'SELECT id FROM customer_addresses WHERE customer_id='), 'Unsichere Rücksuche der neuen Adress-ID ist noch vorhanden.');
$assert(str_contains($service, "render('customer-addresses/edit'"), 'Service rendert die View nicht.');
$assert(str_contains($view, 'SN-Kundennummer'), 'Adressformular fehlt.');
$assert(!str_contains($legacy, "if (\$path === '/system/customer-address/edit')"), 'Legacy-Block ist noch vorhanden.');

// GM-5 (28.11.2026): TL-Nummer je Mandant – änderbar ist die Nummer des Arbeitsmandanten (wie im Kundenformular), nicht fest die des Bestandsmandanten.
$assert(str_contains($service, 'editableTenants(\\App\\Tenancy\\TenantRequestContext::current(), (int)current_user_id())') && !str_contains($service, 'editableTenants(null,'), 'Adresspflege übergibt den Arbeitsmandanten nicht an die TL-Nummernprüfung.');
echo "customer address edit new structure test passed\n";
