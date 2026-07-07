<?php

use App\Http\Controller\StructureCheckController;
use App\Http\Controller\RouteDistanceController;
use App\Http\Controller\DesignPatternController;
use App\Http\Controller\LeadLookupController;
use App\Http\Controller\LeadMailInboxController;
use App\Http\Controller\LeadOutlookInboxController;
use App\Http\Controller\ReferenceDataToolsController;
use App\Http\Controller\RevenueController;
use App\Http\Controller\SignatureSettingsController;
use App\Http\Controller\UserSignatureController;
use App\Http\Router;

$router = new Router();

$router->get('/admin/tools/structure-check', [StructureCheckController::class, 'show']);
$router->get('/admin/settings/design-patterns', [DesignPatternController::class, 'show']);
$router->get('/admin/settings/signatures', [SignatureSettingsController::class, 'index']);
$router->post('/admin/settings/signatures', [SignatureSettingsController::class, 'index']);
$router->get('/admin/signature', [UserSignatureController::class, 'index']);
$router->post('/admin/signature', [UserSignatureController::class, 'index']);
$router->get('/admin/tools/fuel-table', [ReferenceDataToolsController::class, 'fuelTable']);
$router->get('/admin/tools/exchange-rates', [ReferenceDataToolsController::class, 'exchangeRates']);
$router->get('/admin/tools/route-distance', [RouteDistanceController::class, 'show']);
$router->get('/admin/tools/route-distance/address-search', [RouteDistanceController::class, 'addressSearch']);
$router->post('/admin/tools/route-distance/calculate', [RouteDistanceController::class, 'calculate']);
$router->post('/admin/tools/route-distance/save', [RouteDistanceController::class, 'save']);
$router->post('/admin/tools/route-distance/delete', [RouteDistanceController::class, 'delete']);
$router->get('/admin/leads/customer-search', [LeadLookupController::class, 'customerSearch']);
$router->get('/admin/leads/contact-search', [LeadLookupController::class, 'contactSearch']);
$router->get('/admin/leads/customer-context', [LeadLookupController::class, 'customerContext']);
$router->get('/admin/leads/mail-inbox', [LeadMailInboxController::class, 'index']);
$router->get('/admin/leads/mail-inbox/create', [LeadMailInboxController::class, 'create']);
$router->post('/admin/leads/mail-inbox/create', [LeadMailInboxController::class, 'create']);
$router->get('/admin/leads/outlook-inbox', [LeadOutlookInboxController::class, 'index']);
$router->get('/admin/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit']);
$router->post('/admin/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit']);
$router->post('/admin/leads/outlook-inbox/ignore', [LeadOutlookInboxController::class, 'ignore']);
$router->post('/admin/leads/outlook-inbox/refresh', [LeadOutlookInboxController::class, 'refresh']);

$revenueGetRoutes = [
    '/admin/revenue',
    '/admin/revenue/overview',
    '/admin/revenue/bookings',
    '/admin/revenue/bookings/show',
    '/admin/revenue/mappings',
    '/admin/revenue/mapping-edit',
    '/admin/revenue/mapping-save',
    '/admin/revenue/customer-mappings',
    '/admin/revenue/customer-mapping-save',
    '/admin/revenue/customer-mapping-disable',
    '/admin/revenue/imports',
    '/admin/revenue/imports/show',
    '/admin/revenue/import-now',
    '/admin/revenue/import-reprocess',
    '/admin/revenue/encoding-repair',
    '/admin/revenue/cron-key-save',
    '/admin/revenue/profiles',
    '/admin/revenue/profile-edit',
    '/admin/revenue/profile-save',
    '/admin/revenue/profile-preview',
    '/admin/revenue/company-imports',
    '/admin/revenue/company-imports/show',
    '/admin/revenue/company-import-reprocess',
    '/admin/revenue/company-import-report-send',
    '/admin/revenue/customer-search',
    '/admin/revenue/customer-addresses',
];
foreach ($revenueGetRoutes as $routePath) {
    $router->get($routePath, [RevenueController::class, 'handle']);
}

$revenuePostRoutes = [
    '/admin/revenue/mapping-save',
    '/admin/revenue/customer-mapping-save',
    '/admin/revenue/customer-mapping-disable',
    '/admin/revenue/import-now',
    '/admin/revenue/import-reprocess',
    '/admin/revenue/encoding-repair',
    '/admin/revenue/cron-key-save',
    '/admin/revenue/profile-save',
    '/admin/revenue/company-import-reprocess',
    '/admin/revenue/company-import-report-send',
];
foreach ($revenuePostRoutes as $routePath) {
    $router->post($routePath, [RevenueController::class, 'handle']);
}

return $router;
