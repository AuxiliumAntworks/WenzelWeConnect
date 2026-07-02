<?php

use App\Http\Controller\StructureCheckController;
use App\Http\Controller\RouteDistanceController;
use App\Http\Controller\DesignPatternController;
use App\Http\Controller\ReferenceDataToolsController;
use App\Http\Router;

$router = new Router();

$router->get('/admin/tools/structure-check', [StructureCheckController::class, 'show']);
$router->get('/admin/settings/design-patterns', [DesignPatternController::class, 'show']);
$router->get('/admin/tools/fuel-table', [ReferenceDataToolsController::class, 'fuelTable']);
$router->get('/admin/tools/exchange-rates', [ReferenceDataToolsController::class, 'exchangeRates']);
$router->get('/admin/tools/route-distance', [RouteDistanceController::class, 'show']);
$router->get('/admin/tools/route-distance/address-search', [RouteDistanceController::class, 'addressSearch']);
$router->post('/admin/tools/route-distance/calculate', [RouteDistanceController::class, 'calculate']);
$router->post('/admin/tools/route-distance/save', [RouteDistanceController::class, 'save']);
$router->post('/admin/tools/route-distance/delete', [RouteDistanceController::class, 'delete']);

return $router;
