<?php
declare(strict_types=1);
namespace App\Core {final class Database {static function pdo():\PDO{throw new \LogicException('Synthetic preview has no database');}static function optionalPdo():?\PDO{return null;}}}
namespace {
$_GET=json_decode($argv[1]??'{}',true,512,JSON_THROW_ON_ERROR);
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class)use($root):void{if(!str_starts_with($class,'App\\'))return;$file=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file;});
require $root.'/app/Helpers/helpers.php';
function page_back_action(string $href,string $label='Zurück'):void{$GLOBALS['preview_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Download-Protokoll</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
 $headerAsideHtml=isset($GLOBALS['preview_back'])?App\Admin\Ui::button($GLOBALS['preview_back'][1],$GLOBALS['preview_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']):'';
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$offerId=9;$offer=['offer_number'=>'SYN-9','title'=>isset($_GET['long'])?str_repeat('Langer Angebotstitel mit Umlauten ÄÖÜ ',4):'Synthetisches Angebot','customer_name'=>'Kunde Süd & Partner','status'=>'sent'];
$statusLabel='Gesendet';$logInstalled=true;$totalAccessCount=isset($_GET['empty'])?0:2;$uniqueIpCount=isset($_GET['empty'])?0:2;$lastAccess=isset($_GET['empty'])?'':'2026-10-14 10:00:00';
$statusOptions=['sent'=>'Gesendet','downloaded'=>'Heruntergeladen'];$fmtDateTime=static fn($v)=>$v?date('d.m.Y H:i:s',strtotime($v)):'—';$fmtBytes=static fn($v)=>number_format($v/1024,1,',','.').' KB';
$rows=isset($_GET['empty'])?[]:[['created_at'=>'2026-10-14 10:00:00','client_ip'=>'192.0.2.1','proxy_ip'=>'198.51.100.1','user_agent'=>isset($_GET['long'])?str_repeat('Langer Browsername-',20):'Synthetic Browser','filename'=>'Angebot.pdf','file_size'=>2048,'status_before'=>'sent','status_after'=>'downloaded','status_before_key'=>'sent','status_after_key'=>'downloaded','contact_first_name'=>'Anna','contact_last_name'=>'Muster','contact_email'=>'anna@example.invalid','cf_country'=>'AT','accept_language'=>'de-AT','referrer'=>'https://example.invalid/angebot','request_method'=>'GET','request_path'=>'/angebot/download','metadata_json'=>'{"sec_fetch_site":"same-origin"}']];
$tenantId=isset($_GET['tenant'])?1:null;$canOpenPdf=!isset($_GET['no_pdf']);
$view=isset($_GET['baseline'])?$root.'/tests/support/tenant_offer_download_log_baseline.php':$root.'/app/Views/offers/download-log.php';
require $view;
}
