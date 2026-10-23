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
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Leistungsparameter – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top" data-test-post-action="'.htmlspecialchars((string)($_POST['action'] ?? ''), ENT_QUOTES).'">';
 $hasHeaderLogo=false;$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}

$customEur = 'custom_eur_'.str_repeat('a',24);
$customPercent = 'custom_percent_'.str_repeat('b',24);
$customValues=\App\Services\OfferServiceParameterTexts::defaults()+[
 $customEur=>\App\Services\OfferServiceCustomParameter::definition($customEur,['label'=>'Je Palette','unit'=>'je Palette']),
 $customPercent=>\App\Services\OfferServiceCustomParameter::definition($customPercent,['label'=>'Warenversicherung','unit'=>'vom Warenwert'])];
$serviceOptionsPdo->exec('CREATE TABLE offer_settings (setting_key TEXT,setting_value TEXT,is_active INT)');
$serviceOptionsPdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)')->execute([\App\Services\OfferServiceParameterTexts::KEY,json_encode($customValues)]);
$view=$argv[1]??($_GET['view']??'texts');
if ($view === 'catalog') {
 $serviceOptionsPdo->exec('CREATE TABLE offer_block_sectors (code TEXT PRIMARY KEY,name TEXT,description TEXT,sort_order INT,is_active INT,created_at TEXT,updated_at TEXT)');
 $serviceOptionsPdo->query('ALTER TABLE offer_service_options ADD COLUMN custom_price_mode TEXT');
 $serviceOptionsPdo->prepare('UPDATE offer_service_options SET custom_price_mode=? WHERE id=3')->execute([$customPercent]);
 $_GET['edit']=3;
 (new \App\Services\OfferServicesSettingsService())->handle('/system/settings/services');
} elseif ($view === 'rows') {
 $block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
 $items=[];
 foreach([$customEur,$customPercent] as $mode) $items[]=\App\Services\OfferServiceParameterTexts::capture(['title'=>'Paketpreis – synthetische Prüfleistung','price_mode'=>$mode,'price_value'=>'1.50','minimum_value'=>'15','category_codes'=>['ltl'],'countries'=>['AT']]);
 page_back_action('/system/offers/show?id=1','Zurück zum Angebot');page_start('Zusatzleistungen');
 echo '<form>'.\App\Views\OfferServiceOptionsRenderer::optionsFormHtml(\App\Services\OfferServiceOptionsService::formData($items,'service',$block,['service_options_source'=>'offer_snapshot','service_options'=>$items])).'</form>';
 page_end();
} else {
 $defaults=\App\Services\OfferServiceParameterTexts::defaults();$values=$customValues;$newParameter=['label'=>'','unit'=>'','kind'=>'eur'];$revision='synthetic';$error='';
 if (($_GET['state']??'') === 'long') $newParameter=['label'=>str_repeat('Lange Einheit ',12),'unit'=>str_repeat('Bezeichnung ',14),'kind'=>'percent'];
 if (($_GET['state']??'') === 'error') { $values['per_package']['text']=''; $error='Parametertexte müssen 1–240 Zeichen lang sein, ohne HTML oder Zeilenumbrüche.'; }

 require dirname(__DIR__,2).'/app/Views/settings/service-parameters.php';
}
}
