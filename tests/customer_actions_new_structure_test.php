<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/CustomerController.php');
$service = file_get_contents($root . '/app/Services/CustomerActionService.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$actions = [
    '/admin/customers/check-vat' => 'checkVat',
    '/admin/customers/default-offer-contacts' => 'saveDefaultOfferContacts',
    '/admin/customers/request-access/generate' => 'generateRequestAccess',
    '/admin/customers/request-access/update' => 'updateRequestAccess',
];
foreach ($actions as $path => $method) {
    $assert(str_contains($routes, "\$router->post('".$path."', [CustomerController::class, '".$method."'], 'customers.edit');"), 'Deklarative POST-Route fehlt: '.$path);
    $assert(str_contains($controller, 'public function '.$method.'(): void'), 'Controller-Methode fehlt: '.$method);
    $assert(str_contains($service, 'public function '.$method.'(): void'), 'Service-Methode fehlt: '.$method);
    $assert(!str_contains($legacy, "if (\$path === '".$path."')"), 'Legacy-Aktionsblock ist noch vorhanden: '.$path);
}
$assert(substr_count($service, 'csrf_check();') === 4, 'Jede mutierende Kundenaktion muss CSRF prüfen.');
$assert(str_contains($service, "Auth::requirePermission('customers.edit')"), 'Berechtigungsprüfung fehlt im Kundenaktions-Service.');

echo "customer actions new structure test passed\n";
