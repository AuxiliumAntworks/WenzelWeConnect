<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function requirePermission(string $permission): void {} } }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void {} } }
namespace App\Services { function require_login(): void {} }
namespace {
require __DIR__.'/offer_service_options_fixture.php';
function checked(bool $value): string {return $value?' checked':'';}
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Paket-Zusatzleistungen – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 page_back_action('/system/settings/offers','Zurück zu den Einstellungen');$hasHeaderLogo=false;$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}

$serviceOptionsPdo->exec('CREATE TABLE offer_block_sectors(code TEXT PRIMARY KEY,name TEXT,description TEXT,sort_order INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$serviceOptionsPdo->exec("UPDATE offer_service_options SET category_code='piece_goods',category_codes_json='[\"piece_goods\"]'");
$serviceOptionsPdo->exec("UPDATE offer_service_options SET piece_goods_scope='parcel',title='Synthetischer Paket-Zuschlag mit langer Bezeichnung für besondere Zustellbedingungen' WHERE id=3");
if (($_GET['state']??'')==='filled') $_GET['edit']=3;
if (($_GET['state']??'')==='error') $_GET['error']='piece_goods_scope';
$_SERVER['REQUEST_METHOD']='GET';
(new App\Services\OfferServicesSettingsService())->handle('/system/settings/services');
}
