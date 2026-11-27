<?php
declare(strict_types=1);
// Konzept Grundmandant, Paket GM-1 (25.11.2026): shared catalogue pages are tenant-ready, open in every workspace whose
// business area is released (GM1-E1), keep their route permissions and stay reachable for the legacy owner in offer mode.
// Pure in-process checks; tenant context and switches are simulated, no database rows are written.
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Http\{Router,TenantAreaBoundary,TenantOfferRouteBoundary};
use App\Tenancy\{TenantBaseCatalog,TenantRequestContext};

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) { $failures++; fwrite(STDERR, 'FAIL: '.$message.PHP_EOL); }
};
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);

// 1. Every catalogue page is registered, tenant-ready for all its methods and keeps a non-public permission.
foreach (TenantBaseCatalog::PAGES as $path => $area) {
    $check(isset($routes['GET'][$path]), 'Catalogue page registered (GET): '.$path);
    $check(Router::tenantReadyPath($path) === true, 'Catalogue page tenant-ready for every method: '.$path);
    foreach (['GET','POST'] as $method) {
        if (!isset($routes[$method][$path])) continue;
        $access = $routes[$method][$path]['access'];
        $check($access !== Router::PUBLIC && $access !== Router::LOGIN && $access !== [], 'Catalogue keeps its permission ('.$method.'): '.$path);
    }
    $check(TenantAreaBoundary::area($path) === $area, 'Catalogue page belongs to area '.$area.': '.$path);
    $check(TenantBaseCatalog::isCatalog($path.'?edit=1'), 'Catalogue detection ignores query: '.$path);
}
$check(!TenantBaseCatalog::isCatalog('/system/settings/blocks/pdf-layout'), 'Tenant PDF layout is not a shared catalogue');
$check(!TenantBaseCatalog::isCatalog('/system/settings/text-templates'), 'Tenant text templates are not a shared catalogue');
$check(!TenantBaseCatalog::isCatalog('/system/offers/analysis'), 'Status analysis is not a catalogue');

$env = static function (string $reads): void {
    putenv('TENANT_OFFER_READS='.$reads); $_ENV['TENANT_OFFER_READS'] = $reads;
    putenv('APP_ENV=production'); $_ENV['APP_ENV'] = 'production';
};
$areas = static fn(bool $customers, bool $offers, bool $tenders, bool $leads = false): array => ['customers'=>$customers,'offers'=>$offers,'tenders'=>$tenders,'revenue'=>false,'leads'=>$leads];
$wenzel = ['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true];
$further = ['tenant'=>3,'name'=>'WeCombi','legacy_owner'=>false];
$enforce = static function (string $method, string $path): bool {
    http_response_code(200); ob_start();
    $ready = Router::tenantReadyPath($path) === true;
    $ok = TenantAreaBoundary::enforce($path, $ready) && TenantOfferRouteBoundary::enforce($method, $path, $ready);
    ob_end_clean();
    return $ok;
};

// 2. Further tenant: open per released area (GM1-E1), closed otherwise (here without leads).
$env('1');
TenantRequestContext::reset($further + ['areas'=>$areas(true,true,true)], true);
foreach (TenantBaseCatalog::PAGES as $path => $area) {
    $expected = $area !== 'leads';
    $check(TenantAreaBoundary::opens($path) === $expected, 'Further tenant, all areas: link '.($expected ? 'open' : 'closed').': '.$path);
    $check($enforce('GET', $path) === $expected, 'Further tenant, all areas: GET '.($expected ? 'passes' : 'blocked').': '.$path);
    if (isset($routes['POST'][$path])) $check($enforce('POST', $path) === $expected, 'Further tenant, all areas: POST '.($expected ? 'passes' : 'blocked').': '.$path);
}
TenantRequestContext::reset($further + ['areas'=>$areas(true,true,true,true)], true);
$check(TenantAreaBoundary::opens('/system/settings/lead-statuses') && $enforce('GET', '/system/settings/lead-statuses') && $enforce('POST', '/system/settings/lead-statuses'), 'Further tenant with released leads: lead statuses open');
TenantRequestContext::reset($further + ['areas'=>$areas(true,false,false)], true);
foreach (TenantBaseCatalog::PAGES as $path => $area) {
    $expected = $area === 'customers';
    $check(TenantAreaBoundary::opens($path) === $expected, 'Further tenant, customers only: link '.($expected ? 'open' : 'closed').': '.$path);
    $check($enforce('GET', $path) === $expected, 'Further tenant, customers only: GET '.($expected ? 'passes' : 'blocked').': '.$path);
    if (isset($routes['POST'][$path])) $check($enforce('POST', $path) === $expected, 'Further tenant, customers only: POST '.($expected ? 'passes' : 'blocked').': '.$path);
}
TenantRequestContext::reset($further + ['areas'=>$areas(false,false,false)], true);
foreach (TenantBaseCatalog::PAGES as $path => $area) {
    $check(!TenantAreaBoundary::opens($path) && !$enforce('GET', $path), 'Further tenant without releases: closed: '.$path);
}

// 3. Legacy owner: unchanged without offer mode; in offer mode (later switch) the catalogues stay reachable.
TenantRequestContext::reset($wenzel + ['areas'=>$areas(false,false,true)], true);
foreach (TenantBaseCatalog::PAGES as $path => $area) {
    $check(TenantAreaBoundary::opens($path) && $enforce('GET', $path), 'Wenzel without offer mode keeps: '.$path);
}
TenantRequestContext::reset($wenzel + ['areas'=>$areas(true,true,true)], true);
foreach (TenantBaseCatalog::PAGES as $path => $area) {
    $check(TenantAreaBoundary::opens($path) && $enforce('GET', $path), 'Wenzel in offer mode keeps catalogue: '.$path);
    if (isset($routes['POST'][$path])) $check($enforce('POST', $path), 'Wenzel in offer mode keeps catalogue POST: '.$path);
}

// 3b. D12 link helper on catalogue pages: Wenzel without offer mode keeps plain links (unchanged HTML); further tenant
// gets the lock for closed targets.
TenantRequestContext::reset($wenzel + ['areas'=>$areas(false,false,true)], true);
$check(\App\Admin\Ui::tenantLink('Ansprechpartner', '/system/settings/contacts') === '<a class="uk-button uk-button-default" href="/system/settings/contacts">Ansprechpartner</a>', 'Wenzel: contacts link unchanged');
TenantRequestContext::reset($further + ['areas'=>$areas(true,true,true)], true);
foreach (['/system/settings/contacts','/system/settings/departments','/system/settings/contact-roles'] as $path) {
    $check(!TenantAreaBoundary::opens($path) && !$enforce('GET', $path), 'Further tenant: not a shared catalogue, stays closed: '.$path);
    $check(str_contains(\App\Admin\Ui::tenantLink('X', $path), 'disabled title="Im aktuellen Mandanten noch nicht freigegeben"'), 'Further tenant: locked link for '.$path);
}

// 3c. System news reading stays a basic function in every tenant (Nutzerauftrag 25.11.2026); maintenance stays closed.
TenantRequestContext::reset($further + ['areas'=>$areas(false,false,false)], true);
foreach (['/system/news','/system/news/show','/system/news/image'] as $path) $check(TenantAreaBoundary::opens($path) && $enforce('GET', $path), 'Further tenant: news reading open: '.$path);
foreach (['/system/news/manage','/system/news/edit'] as $path) $check(!TenantAreaBoundary::opens($path), 'Further tenant: news maintenance closed: '.$path);

// 4. Emergency switch off / no tenant context: unchanged.
$env('0');
TenantRequestContext::reset(null, true);
foreach (TenantBaseCatalog::PAGES as $path => $area) {
    $check(TenantAreaBoundary::opens($path) && $enforce('GET', $path), 'Without tenant context unchanged: '.$path);
}

// 5. The reduced block view of C-II-c2b is gone (GM1-E4); the block service group has no legacy-only lock.
$controller = (string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/OfferSettingsController.php');
$check(!str_contains($controller, 'tenantPdfTemplates'), 'GM1-E4: no reduced block view for further tenants');
$serviceGroup = (string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/OfferServiceCatalogController.php');
$check(!str_contains($serviceGroup, 'requireLegacy'), 'Block service group has no legacy-only lock');

// 6. Notice (GM1-E2) is rendered centrally by the layout for catalogue pages only.
$layout = (string)file_get_contents(dirname(__DIR__).'/app/Admin/Layout.php');
$check(str_contains($layout, 'TenantBaseCatalog::isCatalog') && str_contains($layout, 'Änderungen gelten für alle Mandanten.'), 'Layout renders the shared-catalogue notice');

TenantRequestContext::reset(null, true);
if ($failures > 0) { fwrite(STDERR, $failures.' failure(s)'.PHP_EOL); exit(1); }
echo 'tenant_base_catalog_test: OK'.PHP_EOL;
