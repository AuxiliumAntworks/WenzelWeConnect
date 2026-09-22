<?php

declare(strict_types=1);

$root=dirname(__DIR__);
$source=file_get_contents($root.'/app/Http/Controller/SystemCronController.php');
$routes=file_get_contents($root.'/app/Http/routes.php');
$legacy=file_get_contents($root.'/public/index.php');
if (!is_string($source)||!is_string($routes)||!is_string($legacy)) {
    fwrite(STDERR, "VAT-Routenquellen konnten nicht gelesen werden.\n");
    exit(1);
}
if(!str_contains($routes,"get('/system/dashboard/monthly-vat-progress', [SystemCronController::class, 'monthlyVatProgress'], Router::SUPERADMIN)")){throw new RuntimeException('Superadmin-Routenschutz fehlt.');}
if(!str_contains($source,'MonthlyVatCheckService::progress(')||!str_contains($source,'Database::pdo()')){throw new RuntimeException('VAT-Fortschrittsdaten fehlen.');}
if(str_contains($legacy,"if (\$path === '/system/dashboard/monthly-vat-progress')")){throw new RuntimeException('VAT-Fortschrittsroute liegt noch im Frontcontroller.');}

fwrite(STDOUT, "monthly VAT progress permission test passed\n");
