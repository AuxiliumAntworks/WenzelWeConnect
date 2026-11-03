<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/CustomerController.php');
$service = file_get_contents($root . '/app/Services/CustomerLogoService.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($routes, '$router->get(\'/system/customers/logo\', [CustomerController::class, \'logo\'], \'customers.view\', true);'), 'Logo-Route fehlt.');
$assert(str_contains($controller, 'public function logo(): never'), 'Logo-Controller fehlt.');
$assert(str_contains($controller, '(new CustomerLogoService())->stream()'), 'Controller verwendet den Logo-Service nicht.');
$assert(str_contains($service, 'Auth::requirePermission(\'customers.view\')'), 'Logo-Berechtigungsprüfung fehlt.');
$assert(str_contains($service, 'App\\Services\\StoredAssetService::customerLogo($customer ?: null)'), 'Sichere Logo-Pfadprüfung fehlt.');
$assert(str_contains($service, 'X-Content-Type-Options: nosniff'), 'MIME-Schutzheader fehlt.');
$assert(!str_contains($legacy, 'if ($path === \'/system/customers/logo\')'), 'Legacy-Logo-Block ist noch vorhanden.');

echo 'customer logo new structure test passed
';
