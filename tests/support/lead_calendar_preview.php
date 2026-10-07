<?php
declare(strict_types=1);
namespace App\Core {
    // Synthetic renderer only: never load the application bootstrap or configuration.
    final class Database { public static function pdo(): \PDO { static $pdo; return $pdo ??= new \PDO('sqlite::memory:'); } }
}
namespace {
require dirname(__DIR__,2).'/vendor/autoload.php';
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function selected($a,$b):string{return (string)$a===(string)$b?' selected':'';}
function page_start($title,$subtitle):void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><div class="wc-page-header__content"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></div></header>';
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$tenant=(int)($argv[1]??0);$state=$argv[2]??'filled';$before=($argv[3]??'')==='before';
$leadAccess=$tenant>0?new App\Tenancy\LeadRecordAccess(App\Core\Database::pdo(),1,$tenant):null;
$monthRaw='2027-01';$monthStart=new DateTimeImmutable($monthRaw.'-01',new DateTimeZone('Europe/Vienna'));
$gridStart=$monthStart->modify('monday this week');$gridEnd=$monthStart->modify('last day of this month')->modify('sunday this week')->modify('+1 day');
$prev='2026-12';$next='2027-02';$type='';$status='';$responsible=0;$keep='&type=&status=&responsible_user_id=0';
$users=[['id'=>1,'name'=>'Maria Muster','first_name'=>'Maria','last_name'=>'Muster']];
$calendarStatusOptions=$calendarStatusLabels=App\Services\LeadCatalogService::defaultStatuses();
$byDay=[];$upcoming=[];
if($state!=='empty')foreach(['appointment','phone','mail','offer_sent','outlook_pending','followup']as$i=>$kind){
    $date='2027-01-12 '.sprintf('%02d:00:00',9+$i);
    $event=['id'=>$i+1,'calendar_at'=>$date,'end_at'=>null,'calendar_type_code'=>$kind,
        'calendar_type_label'=>$kind==='outlook_pending'?'Outlook: zu bearbeiten':App\Services\LeadCatalogService::typeLabel($kind),
        'lead_type_code'=>$kind,'status_code'=>'open','customer_name'=>'Musterunternehmen & Partner GmbH',
        'subject'=>$i===0?str_repeat('Langer Terminbetreff ',8):'Synthetische Aktivität '.($i+1),'description'=>'Beschreibung <script>ungefährlicher Text</script>',
        'user_name'=>'Muster, Maria','offer_number'=>$kind==='offer_sent'?'A-123':'',
        'calendar_href'=>($kind==='offer_sent'?'/system/offers/show?id=':($kind==='outlook_pending'?'/system/leads/outlook-inbox/edit?id=':'/system/leads/show?id=')).($i+1)];
    $byDay['2027-01-12'][]=$event;$upcoming[]=$event;
}
require dirname(__DIR__,2).($before?'/visual/lead-calendar-before.php':'/app/Views/leads/calendar.php');
}
