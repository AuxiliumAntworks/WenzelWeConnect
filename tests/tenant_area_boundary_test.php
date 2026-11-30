<?php
declare(strict_types=1);
// User decision 13 (2026-11-02): only released areas on tenant-ready routes plus basic functions outside the legacy owner.
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Http\TenantAreaBoundary;
use App\Tenancy\{TenantRequestContext,TenantTenderMode,OfferReadMode};

function boundaryCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$run = static function(string $path, bool $tenantReady): array {
    http_response_code(200);
    ob_start(); $allowed = TenantAreaBoundary::enforce($path, $tenantReady); $html = (string)ob_get_clean();
    return [$allowed, http_response_code(), $html];
};
$areas = static fn(bool $customers, bool $offers, bool $tenders): array => ['customers'=>$customers,'offers'=>$offers,'tenders'=>$tenders];
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);

// No tenant context (CLI, anonymous, workspace UI off): unchanged.
TenantRequestContext::reset(null, true);
boundaryCheck($run('/system/leads', false)[0] && $run('/system', false)[0], 'Without context nothing may change');

// Legacy owner: unchanged, even for unreviewed routes and blocked areas.
TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel Logistics GmbH','legacy_owner'=>true,'areas'=>$areas(false,false,false)], true);
foreach (['/system','/system/leads','/system/customers','/system/offers','/system/tenders','/system/settings/offers'] as $path) boundaryCheck($run($path, false)[0], 'Legacy owner must keep '.$path);

// Other tenant: default closed.
TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>$areas(false,false,true)], true);
foreach (TenantAreaBoundary::NEUTRAL as $path) boundaryCheck($run($path, false)[0], 'Basic function must stay reachable: '.$path);
[$allowed, $status] = $run('/system', false);
boundaryCheck(!$allowed && $status === 303, 'Dashboard must lead to the tenant start page');
foreach (['/system/leads','/system/revenue','/system/signature','/system/asset','/system/tools/freight-converter','/system/users','/system/workspace','/system/workspace/searchx','/system/settings/offers','/system/customers','/system/customer-contacts/search','/system/offers'] as $path) {
    [$allowed, $status, $html] = $run($path, false);
    boundaryCheck(!$allowed && $status === 403 && str_contains($html, 'für GlobalMind noch nicht freigegeben') && str_contains($html, '/system/tenant-home'), 'Unreleased/unreviewed area must be blocked with page: '.$path);
}
boundaryCheck($run('/system/tenders', true)[0] && $run('/system/tenders/show', true)[0], 'Released tender area on tenant-ready routes must be reachable');
boundaryCheck(!$run('/system/tenders/portals', false)[0], 'Unreviewed route inside a released area must stay blocked');
boundaryCheck(!$run('/system/offers', true)[0], 'Tenant-ready route of an unreleased area must be blocked');
TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>$areas(false,false,false)], true);
boundaryCheck(!$run('/system/tenders', true)[0], 'Blocked tender area must close tenant-ready routes immediately');

// Every neutral path is a registered LOGIN route (no public or permission route widened by the list).
foreach (TenantAreaBoundary::NEUTRAL as $path) {
    $found = false;
    foreach (['GET','POST'] as $verb) if (isset($routes[$verb][$path])) { $found = true; boundaryCheck($routes[$verb][$path]['access'] === App\Http\Router::LOGIN, 'Neutral path must be a plain login route: '.$path); }
    boundaryCheck($found, 'Neutral path not registered: '.$path);
}
// Nutzerauftrag 25.11.2026: System-News lesen in allen Mandanten; Pflege bleibt beim Bestandsmandanten.
TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>$areas(false,false,false)], true);
foreach (['/system/news','/system/news/show','/system/news/image'] as $path) boundaryCheck($run($path, false)[0] && TenantAreaBoundary::opens($path), 'News reading must be reachable in every tenant: '.$path);
foreach (['/system/news/manage','/system/news/edit','/system/news/save','/system/news/image-upload'] as $path) boundaryCheck(!$run($path, false)[0] && !TenantAreaBoundary::opens($path), 'News management must stay with the legacy owner: '.$path);
// User decision 09.11.2026: own Microsoft mail accounts are a basic function in every tenant; the rest of leads stays closed.
TenantRequestContext::reset(['tenant'=>3,'name'=>'WeCombi','legacy_owner'=>false,'areas'=>$areas(false,false,false)], true);
foreach (TenantAreaBoundary::PERSONAL_MAIL as $path) {
    boundaryCheck($run($path, false)[0] && TenantAreaBoundary::opens($path), 'Personal mail account path must stay reachable: '.$path);
    $found = false;
    foreach (['GET','POST'] as $verb) if (isset($routes[$verb][$path])) {
        $found = true;
        $access = (array)$routes[$verb][$path]['access'];
        boundaryCheck(!in_array(App\Http\Router::PUBLIC, $access, true) && array_diff($access, [App\Http\Router::LOGIN, 'customers.edit']) === [], 'Personal mail path must keep login/customers.edit only: '.$path);
    }
    boundaryCheck($found, 'Personal mail path not registered: '.$path);
}
foreach (['/system/leads','/system/leads/mail-inbox','/system/leads/microsoft/disconnect','/system/leads/outlook-inbox','/system/leads/mail-accounts-x'] as $path) {
    boundaryCheck(!$run($path, false)[0] && !TenantAreaBoundary::opens($path), 'Lead path must stay blocked for further tenants: '.$path);
}
boundaryCheck(TenantAreaBoundary::opens('/system/leads/mail-inbox') === false, 'Inbox link must be hidden on the mail account page');
// User decision 09.11.2026: the personal desk is a basic function in every tenant; routes keep the plain login check.
foreach (TenantAreaBoundary::PERSONAL_WORKSPACE as $path) {
    boundaryCheck($run($path, false)[0] && TenantAreaBoundary::opens($path), 'Personal desk path must stay reachable: '.$path);
    $found = false;
    foreach (['GET','POST'] as $verb) if (isset($routes[$verb][$path])) { $found = true; boundaryCheck($routes[$verb][$path]['access'] === App\Http\Router::LOGIN, 'Personal desk path must be a plain login route: '.$path); }
    boundaryCheck($found, 'Personal desk path not registered: '.$path);
}

boundaryCheck(TenantAreaBoundary::area('/system/offers-archive') === null && TenantAreaBoundary::area('/system/customer-contacts/search') === 'customers', 'Area prefixes must match exact path segments');

// Modes: global switch stays the emergency off; tenant context decides per request.
$set = static function(?string $appEnv, ?string $offers, ?string $tenders): void {
    foreach (['APP_ENV'=>$appEnv,'TENANT_OFFER_READS'=>$offers,'TENANT_TENDER_WORKFLOWS'=>$tenders] as $key => $value) {
        if ($value === null) { unset($_ENV[$key]); putenv($key); } else { $_ENV[$key] = $value; putenv($key.'='.$value); }
    }
};
$set('production', null, '1');
TenantRequestContext::reset(null, true);
boundaryCheck(TenantTenderMode::enabled() && !OfferReadMode::enabled(), 'Without context: tenders by switch, offers off in production');
TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>$areas(false,false,true)], true);
boundaryCheck(TenantTenderMode::enabled(), 'Released legacy owner tenders must use the tenant path');
TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>$areas(false,false,false)], true);
boundaryCheck(!TenantTenderMode::enabled(), 'Blocked tenders must fall back for the legacy owner');
$set('production', '1', '0');
TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>$areas(true,true,true)], true);
boundaryCheck(OfferReadMode::enabled() && !TenantTenderMode::enabled(), 'Released offers on; TENANT_TENDER_WORKFLOWS=0 must switch tenders off');
$set('production', null, '1');
boundaryCheck(!OfferReadMode::enabled(), 'Missing TENANT_OFFER_READS must switch offers off for every tenant');
$set('local', '1', '1');
TenantRequestContext::reset(null, true);
boundaryCheck(OfferReadMode::enabled(), 'Local pilot must stay unchanged');
// Customer mode: own switch + 'customers' release; offer path includes customers; local pilot unchanged.
$setCustomers = static function(?string $value): void { if ($value === null) { unset($_ENV['TENANT_CUSTOMER_READS']); putenv('TENANT_CUSTOMER_READS'); } else { $_ENV['TENANT_CUSTOMER_READS'] = $value; putenv('TENANT_CUSTOMER_READS='.$value); } };
$set('production', null, '1');
foreach ([[null, $areas(true,false,false), false], ['1', $areas(false,false,false), false], ['1', $areas(true,false,false), true], ['0', $areas(true,false,false), false]] as [$switch, $released, $expected]) {
    $setCustomers($switch);
    TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>$released], true);
    boundaryCheck(App\Tenancy\CustomerReadMode::enabled() === $expected, 'Customer mode mismatch for switch '.var_export($switch, true));
}
$setCustomers(null);
TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>$areas(false,false,true)], true);
boundaryCheck(!App\Tenancy\CustomerReadMode::enabled(), 'Legacy owner without release stays on the legacy customer path');
$set('local', '1', '1'); TenantRequestContext::reset(null, true);
boundaryCheck(App\Tenancy\CustomerReadMode::enabled(), 'Local pilot keeps the tenant customer path');
// Grundmandant-Kontext ZM-1 (30.11.2026): everyday functions without company data are basic functions in every tenant.
TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>$areas(false,false,false)], true);
foreach (['/system/impressum','/system/help','/system/help/article','/system/help/context','/system/help/asset','/system/tools/european-holidays','/system/tools/exchange-rates','/system/tools/excel-compare','/system/tools/trailer-loading'] as $path) {
    boundaryCheck($run($path, false)[0] && TenantAreaBoundary::opens($path) && in_array($path, TenantAreaBoundary::NEUTRAL, true), 'Everyday function must be reachable in every tenant: '.$path);
}
// GM-5 (30.11.2026, Nutzerentscheidung alle Mandanten): the customer/person search of the tenant lead form belongs to the
// released leads area and is tenant-ready; without leads release it stays closed.
foreach (['/system/tenant-leads/customer-search','/system/tenant-leads/people-search'] as $path) {
    boundaryCheck(App\Http\Router::tenantReadyPath($path) === true && TenantAreaBoundary::area($path) === 'leads', 'Lead form search must be a tenant-ready leads route: '.$path);
    TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>['customers'=>true,'offers'=>true,'tenders'=>true,'leads'=>true]], true);
    boundaryCheck($run($path, true)[0] && TenantAreaBoundary::opens($path), 'Lead form search reachable with released leads: '.$path);
    TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>['customers'=>true,'offers'=>true,'tenders'=>true,'leads'=>false]], true);
    [$allowed, $status] = $run($path, true);
    boundaryCheck(!$allowed && $status === 403, 'Lead form search closed without leads release: '.$path);
}
echo "PASS: no-context and legacy owner unchanged; other tenants default closed with page (403) and dashboard redirect; basic functions are registered login routes; own Microsoft mail accounts reachable with their permission; released areas only on tenant-ready routes; modes with emergency switches and local pilot.\n";
