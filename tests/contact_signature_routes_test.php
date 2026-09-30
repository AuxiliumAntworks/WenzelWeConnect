<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$router = require __DIR__.'/../app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);
foreach (['/system/customer-contact'=>'customers.edit', '/system/offers/customer-contact'=>'offers.edit'] as $prefix=>$access) {
    $route = $routes['POST'][$prefix.'/signature-extract'] ?? [];
    if (($route['access'] ?? '') !== $access || ($route['handler'][0] ?? '') !== App\Http\Controller\ContactSignatureController::class || isset($routes['GET'][$prefix.'/signature-extract'])) {
        throw new RuntimeException('Signature extraction route or permission missing');
    }
    if ($route['tenantReady'] !== $routes['POST'][$prefix.'/create']['tenantReady']) { throw new RuntimeException('Existing tenant boundary changed'); }
}
$_ENV['CONTACT_SIGNATURE_AI_ENABLED'] = '0';
$signatureEndpoint = '/system/customer-contact/signature-extract';
ob_start(); require __DIR__.'/../app/Views/customer-contacts/signature-ai-controls.php'; $html=ob_get_clean();
if (!str_contains($html, ' disabled') || !str_contains($html, 'noch nicht eingerichtet')) { throw new RuntimeException('Missing unconfigured UI'); }
echo "Contact signature POST routes, permissions, tenant boundary and disabled UI passed.\n";
