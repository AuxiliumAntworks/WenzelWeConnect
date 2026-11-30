<?php
declare(strict_types=1);
// User decisions 09.11.2026: further tenants see their own design in the backend (header, footer, colours, logos,
// favicon) and no navigation entries or header/footer actions whose target is closed there. Requests without tenant
// context stay unchanged; GM-3b-2 (26.11.2026): the legacy owner uses its own design profile, navigation unchanged. Synthetic SQLite data only; never loads .env.
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Admin\Layout;
use App\Http\TenantAreaBoundary;
use App\Tenancy\{TenantBackendDesign,TenantDesignParameterContext,TenantNavigationFilter,TenantRequestContext};

function backendCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach (['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_DESIGN_PARAMETERS'=>'1'] as $k=>$v) { $_ENV[$k]=$v; putenv($k.'='.$v); }

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$pdo->exec('CREATE TABLE tenant_design_parameter_profiles (scope_id INTEGER PRIMARY KEY, values_json TEXT, revision INTEGER, updated_at TEXT)');
$pdo->exec('CREATE TABLE tenant_brand_media (scope_id INTEGER, sha256 TEXT, mime_type TEXT, file_name TEXT, contents BLOB)');
$pdo->exec('CREATE TABLE tenant_design_parameter_assets (sha256 TEXT, mime_type TEXT, file_name TEXT, contents BLOB)');
$logo = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>'; $logoSha = hash('sha256', $logo);
$fav = "\x89PNG-synthetic"; $favSha = hash('sha256', $fav);
$pdo->prepare('INSERT INTO tenant_brand_media VALUES (3,?,?,?,?)')->execute([$logoSha,'image/svg+xml','logo.svg',$logo]);
$pdo->prepare('INSERT INTO tenant_brand_media VALUES (0,?,?,?,?)')->execute([$favSha,'image/png','fav.png',$fav]);
$base = ['admin_brand_title'=>'Basis','admin_footer_company_name'=>'Basis Fuss','color_primary'=>'#112233','asset:site_favicon'=>$favSha,'seo_noindex_nofollow'=>'0'];
$own = ['admin_footer_company_name'=>'WeConnect','admin_brand_subtitle'=>'Arbeitsplattform','asset:main_logo'=>$logoSha];
$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES (0,?,1,"")')->execute([json_encode($base)]);
$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES (3,?,1,"")')->execute([json_encode($own)]);

$operative = ['admin_brand_title'=>'WeConnect','admin_brand_subtitle'=>'LogisticCRM','admin_footer_company_name'=>'Wenzel WeConnect','color_primary'=>'#82BC21','seo_noindex_nofollow'=>'1'];
$areas = ['customers'=>false,'offers'=>false,'tenders'=>true];
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);

// 1. No context: unchanged. Navigation of the legacy owner stays unchanged as well.
foreach ([null, ['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>$areas]] as $context) {
    TenantRequestContext::reset($context, true); TenantBackendDesign::reset();
    if ($context === null) {
        backendCheck(TenantBackendDesign::settings($operative) === $operative, 'Operative design must stay unchanged');
        backendCheck(TenantBackendDesign::assetUrl('main_logo_dark') === null && TenantBackendDesign::name('Wenzel') === 'Wenzel', 'Operative logo/name must stay');
        backendCheck(TenantBackendDesign::media($pdo, 'main_logo') === null, 'No tenant media without tenant context');
    }
    $nav = ['customers'=>['sections'=>[''=>[['/system/customers','Kunden','users']]]]];
    backendCheck(TenantNavigationFilter::navigation($nav) === $nav && TenantNavigationFilter::allows('/system/leads') && TenantNavigationFilter::parent('/system/leads', []) === '/system/leads', 'Navigation must stay unchanged');
}

// 1b. Grundmandant GM-3b-2 (26.11.2026): the legacy owner gets its own design profile (base + own) like every tenant,
// its tenant name as logo alt text and its profile media; crawler policy stays operative.
$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES (1,?,1,"")')->execute([json_encode(['admin_brand_title'=>'WeConnect','color_primary'=>'#82bc21','asset:main_logo_dark'=>$favSha])]);
TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel Logistics GmbH','legacy_owner'=>true,'areas'=>$areas], true); TenantBackendDesign::reset();
$s = TenantBackendDesign::settings($operative);
backendCheck($s['admin_brand_title'] === 'WeConnect' && $s['color_primary'] === '#82bc21' && $s['admin_footer_company_name'] === 'Basis Fuss' && $s['seo_noindex_nofollow'] === '1', 'Legacy owner design not applied: '.json_encode($s));
backendCheck(TenantBackendDesign::name('Wenzel') === 'Wenzel Logistics GmbH', 'Logo alt text must name the legacy owner tenant');
backendCheck(str_contains((string)TenantBackendDesign::assetUrl('main_logo_dark'), 'v='.substr($favSha,0,16)), 'Legacy owner logo from its profile');
backendCheck((TenantBackendDesign::media($pdo, 'main_logo_dark')['contents'] ?? '') === $fav, 'Legacy owner media served from its profile');
$pdo->exec('DELETE FROM tenant_design_parameter_profiles WHERE scope_id=1');

// 2. Further tenant: base + own profile, crawler policy stays operative.
TenantRequestContext::reset(['tenant'=>3,'name'=>'WeCombi','legacy_owner'=>false,'areas'=>$areas], true); TenantBackendDesign::reset();
$s = TenantBackendDesign::settings($operative);
backendCheck($s['admin_footer_company_name'] === 'WeConnect' && $s['admin_brand_subtitle'] === 'Arbeitsplattform' && $s['admin_brand_title'] === 'Basis' && $s['color_primary'] === '#112233', 'Tenant design not applied: '.json_encode($s));
backendCheck($s['seo_noindex_nofollow'] === '1', 'Crawler policy must stay operative');
backendCheck(TenantBackendDesign::name('Wenzel') === 'WeCombi', 'Logo alt text must name the tenant');
$logoUrl = (string)TenantBackendDesign::assetUrl('main_logo_dark');
backendCheck(str_starts_with($logoUrl, '/system/tenant-design-media?key=main_logo_dark&v='.substr($logoSha,0,16)), 'Dark logo must fall back to the tenant main logo: '.$logoUrl);
backendCheck(str_contains((string)TenantBackendDesign::assetUrl('site_favicon', false), 'key=site_favicon'), 'Base favicon must be used');
$pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=0')->execute([json_encode(array_diff_key($base, ['asset:site_favicon'=>1]))]);
TenantBackendDesign::reset();
backendCheck(TenantBackendDesign::assetUrl('site_favicon', false) === null && str_starts_with((string)TenantBackendDesign::assetUrl('site_favicon'), 'data:image/svg+xml'), 'Missing media: favicon falls back, logo stays empty');
$pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=0')->execute([json_encode($base)]);
TenantBackendDesign::reset();
$asset = TenantBackendDesign::media($pdo, 'main_logo_dark');
backendCheck(($asset['contents'] ?? '') === $logo && TenantBackendDesign::media($pdo, 'site_favicon')['contents'] === $fav, 'Tenant/base media must be served');
try { TenantBackendDesign::media($pdo, 'offer_letterhead_pdf'); backendCheck(false, 'Other media keys must be refused'); } catch (DomainException) {}
// A preview context keeps its own values (no double overlay).
backendCheck(TenantDesignParameterContext::within(2, [], static fn() => TenantBackendDesign::current()) === null, 'Active preview must win');
// Layout integration: asset URL and settings path.
backendCheck(str_starts_with(Layout::assetUrl('main_logo_dark', '/asset/public-logo-dark'), '/system/tenant-design-media?'), 'Layout must use the tenant logo');

// 3. Media route: registered plain login basic function.
backendCheck(($routes['GET']['/system/tenant-design-media']['access'] ?? null) === App\Http\Router::LOGIN && in_array('/system/tenant-design-media', TenantAreaBoundary::NEUTRAL, true), 'Media route must be a login basic function');

// 4. Navigation filter for the further tenant (tenders released only).
$nav = [
    'main'=>['sections'=>[''=>[['/system','Dashboard','home'],['/mail','WeMail','mail'],['/system/revenue','Umsatz','x']]]],
    'customers'=>['sections'=>['A'=>[['/system/customers','Kunden','users']]]],
    'offers'=>['sections'=>['Angebote'=>[['/system/offers?scope=mine','Meine','x']],'Ausschreibungen'=>[['/system/tenders','Ausschreibungen','x'],['/system/tenders/sales-potential','Umsatzplanung alt','x']]]],
];
$filtered = TenantNavigationFilter::navigation($nav);
// Nutzerentscheidung 26.11.2026: WeMail is a basic function in every tenant and stays in the main menu.
backendCheck($filtered['main']['sections'][''] === [['/system','Dashboard','home'],['/mail','WeMail','mail']], 'Main: dashboard and WeMail stay, closed areas disappear: '.json_encode($filtered['main']));
backendCheck($filtered['customers']['sections'] === [] && TenantNavigationFilter::parent('/system/customers', $filtered['customers']['sections']) === null, 'Closed customer group must disappear');
backendCheck(array_keys($filtered['offers']['sections']) === ['Ausschreibungen'] && $filtered['offers']['sections']['Ausschreibungen'] === [['/system/tenders','Ausschreibungen','x']], 'Offer group must keep only open tender entries: '.json_encode($filtered['offers']));
backendCheck(TenantNavigationFilter::parent('/system/offers?scope=mine', $filtered['offers']['sections']) === '/system/tenders', 'Parent must lead to the first open entry');
// GM-5 (28.11.2026, 11.2): the tender analysis is tenant-ready and stays visible where tenders are released.
$analysis = TenantNavigationFilter::navigation(['offers'=>['sections'=>['Ausschreibungen'=>[['/system/tenders/analysis','Analyse','x']]]]]);
backendCheck(($analysis['offers']['sections']['Ausschreibungen'] ?? []) === [['/system/tenders/analysis','Analyse','x']], 'Tender analysis visible in released tender area: '.json_encode($analysis));
backendCheck(TenantNavigationFilter::items([['/system/profile','P','u'],['/system/leads/mail-accounts','M','m'],['/system/help','H','q'],['/system/address-book-sync','A','r']]) === [['/system/profile','P','u'],['/system/leads/mail-accounts','M','m']], 'User menu filter wrong');
foreach (['/system/impressum','/system/help/context','/system/settings/offers','/system/settings/improvement-suggestions'] as $closed) backendCheck(!TenantNavigationFilter::allows($closed), 'Closed action must be hidden: '.$closed);
// Nutzerentscheidung 26.11.2026: WeMail is a basic function in every tenant.
backendCheck(TenantNavigationFilter::allows('/mail'), 'WeMail must stay open in every tenant');
// Nutzerauftrag 25.11.2026: „Verbesserung vorschlagen“ ist in allen Mandanten eine Grundfunktion.
backendCheck(TenantNavigationFilter::allows('/system/improvement-suggestions/create'), 'Suggestion button must stay open in every tenant');
// User decision 09.11.2026 (parallel package schreibtisch-mandanten): the personal desk is a basic function, so its
// header buttons and panel stay available in every tenant.
foreach (TenantAreaBoundary::PERSONAL_WORKSPACE as $open) backendCheck(TenantNavigationFilter::allows($open), 'Desk route must stay open: '.$open);
$mobile = TenantNavigationFilter::mobileGroups(['customers'=>['sections'=>[]],'offers'=>['sections'=>$filtered['offers']['sections']],'user'=>['sections'=>[''=>[]]]]);
backendCheck(array_keys($mobile) === ['offers','user'], 'Mobile groups wrong: '.json_encode(array_keys($mobile)));
// Every hidden entry is exactly what the blocking page refuses (same rule).
foreach (['/system/customers','/system/revenue','/system/help','/system/leads'] as $path) {
    http_response_code(200); ob_start(); $allowed = TenantAreaBoundary::enforce($path, false); ob_end_clean();
    backendCheck(!$allowed && !TenantNavigationFilter::allows($path), 'Filter and blocking page differ: '.$path);
}
echo "PASS: no context unchanged; legacy owner gets its own profile design and tenant name (navigation unchanged); further tenant gets its design (base+own, operative crawler policy), own logo/favicon via login basic function, closed navigation entries and header/footer actions hidden by the blocking-page rule.\n";
