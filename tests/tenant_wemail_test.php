<?php
declare(strict_types=1);
// Nutzerentscheidung 26.11.2026: WeMail is a basic function in every tenant; follow-up actions (lead, customer, offer, tender)
// only with released area and active tenant path, otherwise locked; legacy owner and previous path unchanged. Also: the
// global price maintenance is removed. Pure in-process checks; tenant context and switches are simulated, no DB writes.
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Http\{Router,TenantAreaBoundary,TenantOfferRouteBoundary};
use App\Tenancy\{TenantRequestContext,TenantWeMail};

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) { $failures++; fwrite(STDERR, 'FAIL: '.$message.PHP_EOL); }
};
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);
$env = static function (array $values): void { foreach ($values as $k => $v) { putenv($k.'='.$v); $_ENV[$k] = $v; } };
$enforce = static function (string $method, string $path): bool {
    http_response_code(200); ob_start();
    $ready = Router::tenantReadyPath($path) === true;
    $ok = TenantAreaBoundary::enforce($path, $ready) && TenantOfferRouteBoundary::enforce($method, $path, $ready);
    ob_end_clean();
    return $ok;
};
$areas = static fn(bool $customers, bool $offers, bool $tenders, bool $leads): array => ['customers'=>$customers,'offers'=>$offers,'tenders'=>$tenders,'revenue'=>false,'leads'=>$leads];
$further = ['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false];
$wenzel = ['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true];

// 1. Routes: basic WeMail routes keep their permissions; follow-up pages are tenant-ready.
foreach (TenantWeMail::BASIC as $path) $check(isset($routes['GET'][$path]) || isset($routes['POST'][$path]), 'Basic WeMail path registered: '.$path);
foreach ([['GET','/mail/offer'],['POST','/mail/offer'],['GET','/mail/tender-result'],['POST','/mail/tender-result']] as [$m,$p]) {
    $check(($routes[$m][$p]['tenantReady'] ?? null) === true, 'Follow-up page tenant-ready: '.$m.' '.$p);
}
$check(($routes['GET']['/mail']['access'] ?? null) === 'customers.edit' && ($routes['POST']['/mail/compose']['access'] ?? null) === 'customers.edit', 'WeMail permissions unchanged');

// 2. Further tenant without any released area: basic WeMail open, every follow-up locked.
$env(['APP_ENV'=>'production','TENANT_OFFER_READS'=>'1','TENANT_LEAD_WORKFLOWS'=>'1','TENANT_TENDER_WORKFLOWS'=>'1']);
TenantRequestContext::reset($further + ['areas'=>$areas(false,false,false,false)], true);
foreach (TenantWeMail::BASIC as $path) {
    $method = isset($routes['GET'][$path]) ? 'GET' : 'POST';
    $check(TenantAreaBoundary::opens($path) && $enforce($method, $path), 'Further tenant: basic WeMail open: '.$path);
}
foreach (['lead','customer','offer','tender'] as $action) $check(!TenantWeMail::actionOpen($action), 'No releases: follow-up locked: '.$action);
foreach (['/mail/offer','/mail/tender-result','/system/settings/price-adjustments'] as $path) $check(!TenantAreaBoundary::opens($path), 'No releases: closed '.$path);

// 3. Further tenant with all areas released and tenant paths active: everything open.
TenantRequestContext::reset($further + ['areas'=>$areas(true,true,true,true)], true);
foreach (['lead','customer','offer','tender'] as $action) $check(TenantWeMail::actionOpen($action), 'All releases: follow-up open: '.$action);
foreach ([['GET','/mail/offer'],['GET','/mail/tender-result']] as [$m,$p]) $check(TenantAreaBoundary::opens($p) && $enforce($m, $p), 'All releases: open '.$p);

// 4. Released area but inactive tenant path: locked (the previous path would write without tenant).
$env(['TENANT_LEAD_WORKFLOWS'=>'0','TENANT_TENDER_WORKFLOWS'=>'0']);
$check(!TenantWeMail::actionOpen('lead') && !TenantWeMail::actionOpen('tender'), 'Inactive tenant lead/tender path locks the action');
$env(['TENANT_LEAD_WORKFLOWS'=>'1','TENANT_TENDER_WORKFLOWS'=>'1']);
TenantRequestContext::reset($further + ['areas'=>$areas(true,false,false,false)], true);
$check(!TenantWeMail::actionOpen('customer'), 'Customers without offer mode: customer documents would use the previous path, locked');
$check(!TenantWeMail::actionOpen('offer'), 'Offers not released: offer action locked');
try { TenantWeMail::requireAction('offer'); $check(false, 'requireAction must throw'); } catch (DomainException) {}

// 5. Legacy owner and no tenant context: unchanged.
TenantRequestContext::reset($wenzel + ['areas'=>$areas(false,false,true,false)], true);
foreach (['lead','customer','offer','tender'] as $action) $check(TenantWeMail::actionOpen($action), 'Legacy owner: follow-up open: '.$action);
$check(TenantAreaBoundary::opens('/mail') && TenantAreaBoundary::opens('/mail/offer'), 'Legacy owner: WeMail and offer from mail open');
TenantRequestContext::reset(null, true);
foreach (['lead','customer','offer','tender'] as $action) $check(TenantWeMail::actionOpen($action), 'No tenant context: follow-up open: '.$action);

// 6. Inbox markup: open items keep the previous HTML, locked ones use the lock pattern; controllers re-check the target.
$inbox = (string)file_get_contents(dirname(__DIR__).'/app/Views/mail/inbox.php');
$check(str_contains($inbox, "'<a href=\"'.\\e(\$url).'\" role=\"menuitem\"><span uk-icon=\"'.\$icon.'\"></span><span>'.\$label.'</span></a>'"), 'Open menu item HTML unchanged');
$check(substr_count($inbox, 'TenantWeMail::actionOpen(') === 4, 'Inbox checks all four follow-up actions');
$controller = (string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/LeadMailInboxController.php');
$check(str_contains($controller, 'TenantWeMail::actionOpen($target)'), 'Assignment page re-checks the target');
$lookup = (string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/WeMailAssignmentLookupController.php');
$check(str_contains($lookup, "TenantWeMail::actionOpen(\$kind==='lead'?'lead':'customer')"), 'Assignment search re-checks the target');

// 7. Global price maintenance removed (Nutzerentscheidung 26.11.2026).
foreach (['/system/settings/price-adjustments','/system/offers/price-adjustments'] as $path) {
    $check(!isset($routes['GET'][$path]) && !isset($routes['POST'][$path]), 'Price maintenance route removed: '.$path);
}
$check(!is_file(dirname(__DIR__).'/app/Services/OfferPriceAdjustmentSettingsService.php') && !is_file(dirname(__DIR__).'/app/Views/settings/price-adjustments.php'), 'Price maintenance service and view removed');
foreach (['app/Admin/SettingsNavigationCatalog.php','app/Views/settings/blocks.php','app/Views/settings/services.php','app/Admin/Layout.php','app/Http/Controller/OfferSettingsController.php'] as $file) {
    $check(!str_contains((string)file_get_contents(dirname(__DIR__).'/'.$file), 'price-adjustments'), 'No price maintenance link in '.$file);
}

TenantRequestContext::reset(null, true);
if ($failures > 0) { fwrite(STDERR, $failures.' failure(s)'.PHP_EOL); exit(1); }
echo 'tenant_wemail_test: OK'.PHP_EOL;
