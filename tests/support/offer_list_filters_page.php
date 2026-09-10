<?php
declare(strict_types=1);
namespace App\Services { final class SalesAssignmentPolicy { public static function canManage(): bool { return empty($_GET['no_manage']); } } }
namespace {
require __DIR__.'/../../app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';}
function page_end():void {echo '</main></body></html>';}
function alert_saved():void {}
function selected($a,$b):string {return (string)$a===(string)$b?' selected':'';}
function wenzel_admin_list_return_url($uri,$allowed,$fallback):string {return $uri;}
function wenzel_admin_pagination_controls(array $state):string {return '';}
$source=file_get_contents(__DIR__.'/../../public/index.php');preg_match('/^function wenzel_admin_server_live_search_script\(.*?^}\n/ms',$source,$match);eval($match[0]);
parse_str($argv[1]??'',$_GET);$_SERVER['REQUEST_URI']='/admin/offers?'.http_build_query($_GET);
$title='Angebote';$subtitle='';$scope=$_GET['scope']??'all';$offerListScope=null;$approvalScopeActive=false;$approvalSchemaReady=true;$approvalContactIds=[];$approvalContactLabels=[];
$q=$_GET['q']??'';$status=$_GET['status']??'';$offerCompanyId=(int)($_GET['offer_company_id']??0);$offerCompanies=[['id'=>1,'name'=>'Wenzel Logistics']];$statusOptions=['draft'=>'Entwurf','sent'=>'Versendet'];$total=0;$offers=[];$pagination=['per_page'=>25];
$personFilters=App\Services\OfferListPersonFilterService::input($_GET);
$personFilterOptions=[
    'processor'=>['contact:3'=>'Innen, Eva'],
    'sales'=>['contact:2'=>'Außen, Anna','contact:1'=>'Müller, Jörg'],
    'dispatcher'=>['user:8'=>'Dispo, Spot (Tagespreis)','contact:1'=>'Müller, Jörg'],
];
require __DIR__.'/../../app/Views/offers/index.php';

}
