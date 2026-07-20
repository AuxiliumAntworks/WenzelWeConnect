<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Http\Router;
use App\Http\Controller\OfferController;

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$router = require dirname(__DIR__).'/app/Http/routes.php';
if (!$router instanceof Router) { $fail('routes.php must return a Router'); }

try {
    $router->get('/admin/test-without-access', static fn (): string => 'unsafe');
    $fail('new routes without an explicit access declaration must be impossible');
} catch (ArgumentCountError) {
    // Erwartet: Access ist ein Pflichtargument.
}

$reflection = new ReflectionClass($router);
$routesProperty = $reflection->getProperty('routes');
$routes = $routesProperty->getValue($router);
$count = 0;
foreach ($routes as $method => $methodRoutes) {
    foreach ($methodRoutes as $path => $definition) {
        $count++;
        $access = $definition['access'] ?? null;
        if ($access === null || $access === '' || $access === []) {
            $fail($method.' '.$path.' has no access declaration');
        }
        $requirements = is_array($access) ? $access : [$access];
        if (str_starts_with($path, '/admin/') && in_array(Router::PUBLIC, $requirements, true)) {
            $fail($method.' '.$path.' must not be declared public');
        }
    }
}
if ($count < 100) { $fail('unexpectedly few declarative routes were loaded'); }

foreach (['GET', 'POST'] as $method) {
    $offerCreate = $routes[$method]['/admin/offers/create'] ?? null;
    if (!is_array($offerCreate)) { $fail($method.' /admin/offers/create must be declaratively registered'); }
    if (($offerCreate['handler'] ?? null) !== [OfferController::class, 'create']) {
        $fail($method.' /admin/offers/create must use OfferController::create');
    }
    if (($offerCreate['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /admin/offers/create must require offers.edit');
    }
}

$publicRouter = new Router();
$publicRouter->get('/health', static fn (): string => 'ok', Router::PUBLIC);
ob_start();
$handled = $publicRouter->dispatch('GET', '/health');
$output = (string)ob_get_clean();
if (!$handled || $output !== 'ok') { $fail('explicit public routes must remain dispatchable'); }

fwrite(STDOUT, 'router declarative permission tests passed ('.$count." routes)\n");
