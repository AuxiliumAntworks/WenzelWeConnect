<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function can(string $permission): bool { return $permission === 'offers.analytics' && empty($_GET['no_analytics']); } } }
namespace App\Services { final class SalesAssignmentPolicy { public static function canManage(): bool { return empty($_GET['no_manage']); } } }
namespace {
require __DIR__.'/../../app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/offer-pane.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js" defer></script><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>'; if (!empty($_GET['workspace'])) { $tenant=5; $workspace='pane-test'; $version='test'; require __DIR__.'/../../app/Views/workspace/shell.php'; }}
function page_end():void {echo '</main><script src="/assets/admin/offer-pane.js"></script><script src="/assets/admin/row-link.js?v=1"></script></body></html>';}
function alert_saved():void {}
function selected($a,$b):string {return (string)$a===(string)$b?' selected':'';}
function wenzel_admin_list_return_url($uri,$allowed,$fallback):string {return $uri;}
function wenzel_admin_pagination_controls(array $state):string {return '';}
$_SESSION=[];
parse_str($argv[1]??'',$_GET);$_SERVER['REQUEST_URI']='/system/offers?'.http_build_query($_GET);
$tenantId=(int)($_GET['tenant']??0);$tenant=['name'=>'Testmandant'];$canCreateTenantOffer=empty($_GET['no_create']);
$title='Angebote';$subtitle='';$scope=$_GET['scope']??'all';$offerListScope=null;$approvalScopeActive=false;$approvalSchemaReady=true;$approvalContactIds=[];$approvalContactLabels=[];
$q=$_GET['q']??'';$status=$_GET['status']??'';$offerCompanyId=(int)($_GET['offer_company_id']??0);$offerCompanies=[['id'=>1,'name'=>'Wenzel Logistics']];$statusOptions=['draft'=>'Entwurf','sent'=>'Versendet'];$total=0;$offers=[];$pagination=['per_page'=>25];
if (!empty($_GET['layout_rows'])) {
    $approvalScopeActive = !empty($_GET['approval']);
    $offers = [[
        'id'=>1,'offer_number'=>'AN26-01234','main_customer_number'=>'12345',
        'customer_name'=>'Musterkunde Logistik GmbH','title'=>isset($_GET['title_length']) ? str_repeat('Ä', (int)$_GET['title_length']) : 'Transportangebot',
        'project_name'=>empty($_GET['no_project']) ? 'Herbstprojekt' : '','offer_date'=>'2026-09-21','valid_until'=>'2026-10-05',
        'status'=>'sent','status_key'=>'sent','status_html'=>'<span class="uk-label">Versendet</span>',
        'owner_name'=>'Eva Muster','sales_contact_names'=>['Anna Beispiel'],
        'dispatcher_contact_names'=>['Max Dispo','Eva Dispo'],'approval_status'=>'pending',
    ]];
    $total = 1;
}
if ($offers && !empty($_GET['download_tooltip'])) {
    $offers[0]['status'] = 'downloaded';
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE offer_public_pdf_access_log (offer_id INTEGER, created_at TEXT)');
    $pdo->exec("INSERT INTO offer_public_pdf_access_log VALUES (1, '2026-09-21 13:28:33')");
    $offers = (new App\Services\OfferListDownloadService())->enrich($pdo, $offers);
    $offers = App\Views\OfferStatusRenderer::rows($offers, []);
}
if ($offers && isset($_GET['revocation'])) { $offers[0]['validity_revocation_text'] = (string)$_GET['revocation']; }
$canViewOfferSalesPotential = !empty($_GET['sales_access']);
if ($offers) { $offers[0] += ['expected_revenue'=>'25000.50','expected_revenue_period'=>'month','closing_probability'=>75]; }
$personFilters=App\Services\OfferListPersonFilterService::input($_GET);
$personFilterOptions=[
    'processor'=>['contact:3'=>'Innen, Eva'],
    'sales'=>['contact:2'=>'Außen, Anna','contact:1'=>'Müller, Jörg'],
    'dispatcher'=>['user:8'=>'Dispo, Spot (Tagespreis)','contact:1'=>'Müller, Jörg'],
];
$pagination=App\Services\PaginationService::state($_GET,$total);
require __DIR__.'/../../app/Views/offers/index.php';

}
