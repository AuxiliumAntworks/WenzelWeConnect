<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' && !in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(403);exit;}
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
function e(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function alert_saved():void{}
function csrf_field():string{return '';}
function page_back_action(string $url,string $label):void{$GLOBALS['back']=App\Admin\Ui::button($label,$url,'secondary','arrow-left',['class'=>'wc-page-header__back']);}
function page_start(string $title,string $subtitle):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
 foreach(['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css'] as $url)echo '<link rel="stylesheet" href="'.$url.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Werkzeuge</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions w-page-header-aside">'.($GLOBALS['back']??'').'</div></header>';
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/country-select.js"></script></body></html>';}
$root=dirname(__DIR__,2);$ready=($_GET['mode']??'')!=='missing';$year=0;$country='';$query='';$years=[2025,2026,2027,2028,2029];$coverageYears=[2026,2027,2028,2029];$coverage=['open'=>127,'total'=>128];$countries=App\Services\EuropeanHolidayService::countryNames();
$rows=[];$sources=[];$upcoming=[];
if(($_GET['mode']??'')!=='empty'){
 foreach(['2026-11-01','2027-01-01','2028-01-01','2029-01-01'] as $i=>$date){$rows[]=['id'=>$i+1,'holiday_date'=>$date,'holiday_name'=>$i===3?'Synthetischer Feiertagsname mit besonders langem Namen für die Layoutprüfung':'New Year’s Day','country_code'=>'GB','country_name'=>'Vereinigtes Königreich','holiday_type'=>'national'];}
 $sources=[1=>['source_url'=>'https://www.gov.uk/bank-holidays','holiday_date'=>$rows[0]['holiday_date'],'holiday_name'=>$rows[0]['holiday_name'],'country_code'=>'GB']];
 $upcoming=[$rows[0]+['country_codes'=>'AT, BE, DE, GB']];
}
if(($_GET['view']??'')==='cron'){$cronKey='synthetic';require $root.'/app/Views/system/cron-jobs.php';}
elseif(($_GET['view']??'')==='dashboard'){page_start('Dashboard','Synthetische Feiertagsprüfung');$rows[0]['_sources']=$sources;App\Views\DashboardHolidayRenderer::render([$rows[0]+['country_codes'=>'AT, BE, DE, GB']],true);page_end();}
else require $root.'/app/Views/system/european-holidays.php';
