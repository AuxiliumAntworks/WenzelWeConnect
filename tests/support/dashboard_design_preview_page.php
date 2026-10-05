<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static function can(string $permission):bool{return empty($_GET['restricted']) && ($permission !== 'offers.templates' || empty($_GET['no_settings']));}
        public static function isSysadmin(int $id=0):bool{return empty($_GET['restricted']);}
        public static function isSuperadmin(int $id=0):bool{return empty($_GET['restricted']);}
        public static function user():array{return ['id'=>1,'name'=>'Test User'];}
    }
}
namespace App\Services { final class SalesAssignmentPolicy { public static function canManage():bool{return empty($_GET['restricted']);} } }
namespace App\Core { final class Database { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } } public static function pdo(): \PDO {throw new \RuntimeException('No database in navigation fixture');} } }
namespace App\Help { final class HelpService { public static function canView(?array $user=null):bool{return empty($_GET['restricted']);} } }
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(preg_match('~^/(assets|vendor)/~',$path)){
 $file=realpath($root.'/public'.$path);$pub=realpath($root.'/public');
 if(!$file||!str_starts_with($file,$pub.'/')){http_response_code(404);exit;}
 $mime=['css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','woff2'=>'font/woff2','woff'=>'font/woff','ttf'=>'font/ttf','png'=>'image/png'];header('Content-Type: '.($mime[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;
}
require $root.'/app/bootstrap.php';
function current_user_is_superadmin():bool{return true;}
function page_start(string $title,string $subtitle=''):void{
 App\Admin\Layout::htmlStart($title);
 ob_start();App\Admin\Layout::nav(['id'=>1,'name'=>'Synthetische Prüfung'],'/system');$nav=ob_get_clean();
 $view=new App\Views\ViewRenderer();
 $tenants=[['id'=>1,'code'=>'wenzel','name'=>'Wenzel Logistics GmbH'],['id'=>2,'code'=>'globalmind','name'=>'Global Mind'],['id'=>3,'code'=>'wecombi','name'=>isset($_GET['long'])?'WeCombi mit einem besonders langen Mandantennamen für die Darstellung':'WeCombi']];
 $selected=(int)($_GET['design_preview']??0);
 $switch=$view->render('tenancy/workspace-switch',['state'=>['current'=>$tenants[0],'available'=>[$tenants[0]],'revision'=>'fixture'],'forms'=>[1=>[]],'actor'=>1,'designPreviews'=>isset($_GET['before'])?[]:$tenants,'previewTenant'=>$selected?($tenants[$selected-1]??null):null]);
 echo '<link rel="stylesheet" href="/assets/admin/tenant-workspace.css">'.str_replace($view->render('tenancy/workspace-preview'),$switch,$nav);
 echo '<main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom">';
}
function page_end():void{echo '</main>';App\Admin\Layout::htmlEnd();}
$title='Dashboard';

$scope = ['mode' => 'contact', 'label' => 'Verkauf'];
$greetingData = ['now' => new DateTimeImmutable('2026-09-28'), 'scopeLabel' => 'Verkauf', 'greeting' => 'Guten Morgen!', 'quoteText' => 'Persönliche Übersicht'];
$ready = true;
$stats = ['my_offers' => 1234, 'open_offers' => 123, 'sent_offers' => 456, 'accepted_offers' => 321, 'my_customers' => 78];
$offers = $customers = $fuelPriceData = $usdEurRateData = [];
$holidayRows = [
    ['holiday_date' => '2026-10-03', 'holiday_name' => 'Tag der Deutschen Einheit', 'country_codes' => 'DE'],
    ['holiday_date' => '2026-10-12', 'holiday_name' => 'Nationalfeiertag', 'country_codes' => 'ES'],
    ['holiday_date' => '2026-11-01', 'holiday_name' => 'Allerheiligen', 'country_codes' => 'AT, BE, DE, ES, FR, HR, IT, LU, PL, PT, SI, SK'],
];
$holidaysReady = $isSuperadmin = true;
$metrics = ['addresses', 'subaddresses', 'contacts', 'offers', 'price_requests', 'users', 'wenzel_contacts', 'revenue_records'];
$dataDashboard = ['counts' => array_fill_keys($metrics, 1234567), 'available' => array_fill_keys($metrics, true), 'generated_at' => '2026-09-28 09:00:00'];
$dataDashboard['available']['users'] = false;
$fuelPriceData = ['rows' => [], 'fetched_at' => '2026-09-28 09:00:00', 'is_stale' => true, 'error' => 'Test: Quelle nicht erreichbar'];
foreach (['28.09.2026', '21.09.2026', '14.09.2026', '07.09.2026', '31.08.2026', '24.08.2026'] as $date) {
    $fuelPriceData['rows'][] = ['date' => $date, 'diesel' => 1.567, 'eurosuper' => 1.654, 'super_plus' => 1.876, 'heating_oil_2000' => 1.234, 'heating_oil_station' => 1.345];
}

$selected=(int)($_GET['design_preview']??0);
$designPreview=$selected?['tenant'=>['id'=>$selected,'name'=>$selected===2?'Global Mind':'WeCombi']]:null;
$render=static function()use($title,$scope,$greetingData,$ready,$stats,$offers,$customers,$fuelPriceData,$usdEurRateData,$holidayRows,$holidaysReady,$isSuperadmin,$dataDashboard,$designPreview):void{require __DIR__.'/../../app/Views/dashboard/index.php';};
if($selected){App\Tenancy\TenantDesignParameterContext::within($selected,['color_primary'=>$selected===2?'#53b89b':'#145aa3','color_success'=>$selected===2?'#53b89b':'#145aa3'],$render,['dashboard_preview'=>$designPreview['tenant']]);}else{$render();}
}
