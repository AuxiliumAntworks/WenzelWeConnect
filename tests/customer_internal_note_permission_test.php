<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$routes=file_get_contents($root.'/app/Http/routes.php');
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
$legacy=file_get_contents($root.'/public/index.php');
if(!is_string($routes)||!is_string($controller)||!is_string($legacy)){throw new RuntimeException('offer route sources unavailable');}
if(!str_contains($routes, "\$router->get('/system/offers/customer-internal-note', [OfferController::class, 'customerInternalNote'], 'customers.view');")){throw new RuntimeException('customer internal note permission missing');}
if(!str_contains($controller,'public function customerInternalNote(): void')||!str_contains($controller,'Database::pdo()')){throw new RuntimeException('customer internal note controller implementation missing');}
if(str_contains($legacy,"if (\$path === '/system/offers/customer-internal-note')")){throw new RuntimeException('customer internal note remains in legacy route dispatch');}
echo "customer internal note permission test passed\n";
