<?php
declare(strict_types=1);
// Paket C-II-d d2/d4/d5 (decisions D7, D6, D10, 25.11.2026): the remaining offer routes are tenant-ready; the global price
// maintenance was removed (Nutzerentscheidung 26.11.2026). Pure in-process checks, no DB writes.
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Http\{Router,TenantAreaBoundary,TenantOfferRouteBoundary};
use App\Tenancy\TenantRequestContext;

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) { $failures++; fwrite(STDERR, 'FAIL: '.$message.PHP_EOL); }
};
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);

// 1. Remaining routes tenant-ready with unchanged permissions.
$expected = [
    ['GET','/system/offers/analysis',['offers.view','offers.analytics']],
    ['GET','/system/offers/freight-pdf-check','offers.view'], ['POST','/system/offers/freight-pdf-check','offers.view'],
    ['GET','/system/offers/from-mail/create','offers.edit'], ['POST','/system/offers/from-mail/create','offers.edit'],
];
foreach ($expected as [$method,$path,$access]) {
    $check(($routes[$method][$path]['tenantReady'] ?? null) === true, 'Tenant-ready: '.$method.' '.$path);
    $check(($routes[$method][$path]['access'] ?? null) === $access, 'Permission unchanged: '.$method.' '.$path);
}
$open = [];
foreach ($routes as $method => $list) foreach ($list as $path => $route) {
    if (($path === '/system/offers' || str_starts_with($path, '/system/offers/')) && !$route['tenantReady']) $open[$method.' '.$path] = true;
}
ksort($open);
// Nutzerentscheidung 26.11.2026: global price maintenance removed – no offer path without tenant route any more.
$check($open === [], 'Every offer route is tenant-ready: '.implode(', ', array_keys($open)));
$check(!isset($routes['GET']['/system/offers/price-adjustments']) && !isset($routes['GET']['/system/settings/price-adjustments']), 'Price maintenance routes removed');

// 2. Boundaries: further tenant with released offers reaches the routes; WeMail itself stays outside the tenant areas.
putenv('TENANT_OFFER_READS=1'); $_ENV['TENANT_OFFER_READS'] = '1'; putenv('APP_ENV=production'); $_ENV['APP_ENV'] = 'production';
TenantRequestContext::reset(['tenant'=>3,'name'=>'WeCombi','legacy_owner'=>false,'areas'=>['customers'=>true,'offers'=>true,'tenders'=>true,'revenue'=>false,'leads'=>false]], true);
foreach (['/system/offers/analysis','/system/offers/freight-pdf-check','/system/offers/from-mail/create'] as $path) {
    $check(TenantAreaBoundary::opens($path) && TenantOfferRouteBoundary::opens($path), 'Further tenant: open '.$path);
}
// Nutzerentscheidung 26.11.2026: WeMail is a basic function; "Angebot aus Mail" follows the offer area (tenant_wemail_test).
$check(TenantAreaBoundary::opens('/mail') && TenantAreaBoundary::opens('/mail/offer'), 'WeMail and offer from mail open for a tenant with released offers');
TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>['customers'=>true,'offers'=>true,'tenders'=>true,'revenue'=>false,'leads'=>false]], true);
foreach (['/system/offers/analysis','/system/offers/freight-pdf-check','/system/offers/from-mail/create','/mail/offer'] as $path) {
    $check(TenantAreaBoundary::opens($path), 'Legacy owner in offer mode (after its switch): open '.$path);
}
TenantRequestContext::reset(null, true);

// 3. D10: viewing requires the tenant read right, re-enabling the block edit right and the edit lock, before the write.
$diagnostic = (string)file_get_contents(dirname(__DIR__).'/app/Services/OfferDiagnosticService.php');
$view = strpos($diagnostic, "LegacyOfferTenantGate::offer(\$offerId,'view')");
$edit = strpos($diagnostic, "Auth::requirePermission('offers.edit');if(\$offerId>0){\\App\\Tenancy\\LegacyOfferTenantGate::offer(\$offerId);if(\\App\\Services\\OfferEditLockService::blockIsLocked(\$pdo,\$offerId))");
$write = strpos($diagnostic, 'UPDATE offer_block_instances SET is_enabled=1');
$check($view !== false && $edit !== false && $write !== false && $view < $edit && $edit < $write, 'D10: read check, then edit right + tenant edit + lock before re-enabling');

// 4. D6: no legacy-only lock in the mail offer chain; inbox action shown in the offer mode.
$controller = (string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/MailOfferController.php');
$service = (string)file_get_contents(dirname(__DIR__).'/app/Services/MailOfferDraftService.php');
$check(!str_contains($controller, 'requireLegacy') && str_contains($controller, "requireAction(\$actor,(int)\$context['tenant'],'create')"), 'D6: controller checks the tenant create right instead of the legacy lock');
$check(str_contains($service, 'if($tenant===null)\App\Tenancy\LegacyOfferAccess::requireLegacy();') && str_contains($service, 'TenantOfferWriter($pdo))->save('), 'D6: tenant drafts go through TenantOfferWriter, previous path keeps its guard');
$check(str_contains($controller, 'TenantOfferSourceMailImport'), 'D6: original mail via the tenant original-mail boundary');
$inbox = (string)file_get_contents(dirname(__DIR__).'/app/Views/mail/inbox.php');
$check(str_contains($inbox, "\$offerAction = \\App\\Auth\\Auth::can('offers.edit')\n") && !str_contains($inbox, "can('offers.edit') && !\\App\\Tenancy\\OfferReadMode::enabled()"), 'D6: "Angebot aus Mail" not hidden in the offer mode');

if ($failures > 0) { fwrite(STDERR, $failures.' failure(s)'.PHP_EOL); exit(1); }
echo 'tenant_offer_c2d_rest_test: OK'.PHP_EOL;
