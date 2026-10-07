<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {public static function can(string $permission):bool{return true;}}}
namespace App\Services {final class LeadCatalogService {
    public static function types():array{return ['phone'=>'Telefonat','appointment'=>'Termin','mail'=>'Mail'];}
    public static function typeIcon(string $type):string{return $type==='appointment'?'calendar':'mail';}
    public static function typeLabel(string $type):string{return self::types()[$type]??$type;}
    public static function label(array $labels,string $code):string{return $labels[$code]??$code;}
}}
namespace {
require dirname(__DIR__,2).'/vendor/autoload.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function selected(mixed $v,mixed $expected):string{return $v===$expected?' selected':'';}
function alert_saved():void{}
function page_start(string $title,string $subtitle):void {
    echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Leads</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div></header>';
}
function page_end():void{}
$_SESSION=[];$_GET=['page'=>'1'];$_SERVER['REQUEST_URI']='/system/leads';
$leadAccess=new \App\Tenancy\LeadRecordAccess(new \PDO('sqlite::memory:'),1,2);
$pageTitle='Alle Leads';$pageSubtitle='Kundenbezogene Telefonate, Termine und Mails zentral erfassen.';
$query=$type=$status=$responsibleUserFilter=$scope='';$offerId=0;$completion='active';$leadTotal=70;$softDeleteEnabled=true;$showDeleted=false;
$pagination=\App\Services\PaginationService::state($_GET,$leadTotal);
$leadStatusOptions=$leadStatusLabels=['open'=>'Offen','completed'=>'Abgeschlossen','waiting_customer'=>'Wartet auf Kunden'];
$leadFilterUsers=[['id'=>1,'name'=>'Alexandra Muster mit langem Doppelnamen','display_name'=>'Muster mit langem Doppelnamen, Alexandra']];
$rows=[];
foreach(['now','+2 days','-3 days']as$i=>$date){$rows[]=['id'=>$i+1,'customer_id'=>1,'customer_name'=>'Synthetisches Unternehmen für internationale Transporte','subject'=>str_repeat('Langer synthetischer Leadbetreff ',3),'lead_type_code'=>$i===1?'appointment':'mail','status_code'=>'open','offer_number'=>'','user_name'=>'Alexandra Muster mit langem Doppelnamen','start_at'=>date('Y-m-d H:i:s',strtotime($date)),'list_date_kind'=>$i===2?'follow_up':'activity','list_follow_up_at'=>$i===2?date('Y-m-d H:i:s',strtotime($date)):null,'follow_up_count'=>$i===2?2:0];}
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
echo '</head><body class="wc-design-system"><main class="uk-container w-container">';
require ($argv[1]??'')==='before'?dirname(__DIR__,2).'/visual/lead-list-before.php':dirname(__DIR__,2).'/app/Views/leads/index.php';
echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/responsive-admin.js"></script><script src="/assets/admin/row-link.js"></script></body></html>';
}
