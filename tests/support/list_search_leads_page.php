<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function can(string $permission): bool { return empty($_GET['no_mail']); } } }
namespace {
require __DIR__.'/../../app/bootstrap.php';
function page_start(string $title, string $subtitle=''): void { echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js" defer></script><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></header>'; }
function page_end(): void { echo '</main></body></html>'; }
function alert_saved(): void {}
function selected($a,$b): string { return (string)$a === (string)$b ? ' selected' : ''; }
parse_str($argv[1] ?? '', $_GET);
$_SESSION=[]; $_SERVER['REQUEST_URI']='/system/leads?'.http_build_query($_GET);
$leadAccess=isset($_GET['tenant'])?new \App\Tenancy\LeadRecordAccess(new PDO('sqlite::memory:'),1,(int)$_GET['tenant']):null;
$pageTitle='Alle Leads';$pageSubtitle='Isolierte Vorschau mit synthetischen Daten.';
$query=$_GET['q']??'';$type=$_GET['type']??'';$status=$_GET['status']??'';$completion=$_GET['completion']??'active';$responsibleUserFilter=$_GET['responsible_user_id']??'';
$scope=$_GET['scope']??'';$offerId=(int)($_GET['offer_id']??0);$leadTotal=1;$softDeleteEnabled=true;$showDeleted=false;
$leadFilterUsers=[['id'=>7,'name'=>'Michaela Muster mit besonders langem Familiennamen','display_name'=>'Muster mit besonders langem Familiennamen, Michaela']];
$leadStatusOptions=$leadStatusLabels=['open'=>'Offen','completed'=>'Erledigt'];
$rows=$query==='KeinTreffer' ? [] : [['id'=>1,'subject'=>'Synthetischer Testlead','lead_type_code'=>'phone','status_code'=>'open','customer_id'=>1,'customer_name'=>'Beispielunternehmen mit langem Namen','offer_number'=>'TEST-001','user_name'=>'Michaela Muster mit besonders langem Familiennamen','contact_name'=>'Testkontakt','list_date_kind'=>'activity','activity_at'=>'2026-10-10 12:00:00']];
$pagination=App\Services\PaginationService::state($_GET,count($rows));
require __DIR__.'/../../app/Views/leads/index.php';
}
