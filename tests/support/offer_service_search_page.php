<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function requirePermission(string $permission): void {} } }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void {} } }
namespace App\Services {
 function require_login(): void {}
 function csrf_check(): void { if (($_POST['_csrf'] ?? '') !== 'synthetic') throw new \DomainException('csrf'); }
 function redirect(string $url): never { throw new \LogicException($url); }
}

namespace {
require __DIR__.'/offer_service_options_fixture.php';
function checked(bool $value): string {return $value?' checked':'';}
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{
 page_back_action('/system/settings/offers','Zurück zu den Einstellungen');
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Leistungssuche – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top" data-test-post-action="'.htmlspecialchars((string)($_POST['action'] ?? ''), ENT_QUOTES).'">';
 $hasHeaderLogo=false;$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}


$serviceOptionsPdo->exec('CREATE TABLE offer_block_sectors (code TEXT PRIMARY KEY,name TEXT,description TEXT,sort_order INT,is_active INT,created_at TEXT,updated_at TEXT)');
$serviceOptionsPdo->exec('CREATE TABLE offer_settings (setting_key TEXT,setting_value TEXT,is_active INT)');
foreach (['created_at TEXT','updated_at TEXT','custom_price_mode TEXT'] as $column) $serviceOptionsPdo->query('ALTER TABLE offer_service_options ADD COLUMN '.$column);
$serviceOptionsPdo->exec("UPDATE offer_service_options SET sector_codes_json='[\"road\"]' WHERE id IN (1,3,4)");
$serviceOptionsPdo->exec("UPDATE offer_service_options SET title='Österreichische Ladehilfe', description='Entladen an der Rampe', price_note='Je Palette' WHERE id=3");
$serviceOptionsPdo->exec("UPDATE offer_service_options SET sector_codes_json='[\"sea\"]', description='Entladen' WHERE id=5");
if (!defined('SERVICE_SEARCH_TEST_NO_RENDER')) {
    (new \App\Services\OfferServicesSettingsService())->handle('/system/settings/services');
}
}
