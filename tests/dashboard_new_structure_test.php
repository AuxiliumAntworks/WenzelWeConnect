<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/DashboardController.php');$service=file_get_contents($root.'/app/Services/DashboardService.php');$view=file_get_contents($root.'/app/Views/dashboard/index.php');
foreach([$controller,$service,$view] as $source)if($source===false)throw new RuntimeException('dashboard component missing');
if(str_contains($controller,'wenzel_admin_dashboard_dispatch'))throw new RuntimeException('dashboard controller still delegates to legacy dispatch');
foreach(['DashboardService','dashboard/index','\App\Services\M365SelectionService::status'] as $needle)if(!str_contains($controller,$needle))throw new RuntimeException('dashboard controller incomplete: '.$needle);
foreach(['DashboardOfferScopeService::scope','my_offers','my_customers','LIMIT 10'] as $needle)if(!str_contains($service,$needle))throw new RuntimeException('dashboard service incomplete: '.$needle);
foreach(['DashboardGreetingRenderer::render','DashboardHolidayRenderer::render','SuperadminDataDashboard::render','DashboardReferenceRenderer::fuelTable','DashboardReferenceRenderer::usdCard'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('dashboard view incomplete: '.$needle);
echo "dashboard new structure test passed\n";
