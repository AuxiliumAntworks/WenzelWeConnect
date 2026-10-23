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
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $hasHeaderLogo=false;$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}

$view=$argv[1]??($_GET['view']??'texts');
if ($view === 'rows') {
 $block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
 $items=[];
 foreach(['percent_goods_value'] as $mode) $items[]=\App\Services\OfferServiceParameterTexts::capture(['title'=>'Warenwertzuschlag – synthetische Prüfleistung','price_mode'=>$mode,'price_value'=>'1.50','minimum_value'=>'15','category_codes'=>['ltl'],'countries'=>['AT']]);
 page_back_action('/system/offers/show?id=1','Zurück zum Angebot');page_start('Zusatzleistungen');
 echo '<form>'.\App\Views\OfferServiceOptionsRenderer::optionsFormHtml(\App\Services\OfferServiceOptionsService::formData($items,'service',$block,['service_options_source'=>'offer_snapshot','service_options'=>$items])).'</form>';
 page_end();
} else {
 $defaults=\App\Services\OfferServiceParameterTexts::defaults();$values=$defaults;$revision='synthetic';$error='';
 if (($_GET['state']??'') === 'long') $values['percent_goods_value']=['label'=>str_repeat('Warenwert ',24),'text'=>'{betrag} % vom Warenwert '.str_repeat('laut Vereinbarung ',11)];
 if (($_GET['state']??'') === 'error') { $values['percent_goods_value']['text']=''; $error='Parametertexte müssen 1–240 Zeichen lang sein, ohne HTML oder Zeilenumbrüche.'; }

 require dirname(__DIR__,2).'/app/Views/settings/service-parameters.php';
}
}
