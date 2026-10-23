<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
function e(string $value): string {return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
function csrf_field(): string {return '<input type="hidden" name="_csrf" value="synthetic">';}
function page_back_action(string $href,string $label='Zurück',array $attributes=[]): void {$GLOBALS['back']=\App\Admin\Ui::button($label,$href,'secondary','arrow-left',array_merge($attributes,['class'=>'wc-page-header__back']));}
function page_start(string $title,string $subtitle=''): void {
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sperrigkeitseinheiten – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $hasHeaderLogo=false;$compact=false;$kicker='Einstellungen';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
 $headerAsideHtml=\App\Admin\SettingsNavigation::backButton('/system/settings/bulkiness-units').' '.($GLOBALS['back']??'');
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end():void {echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/row-link.js"></script></body></html>';}
$state=$argv[1]??'new';
$rows=\App\Services\FreightBulkinessUnitCatalog::defaults();
$rows['unit_'.str_repeat('a',24)]=['name'=>'Europalette mit Sondermaßen','previous'=>[]];
$rows['unit_'.str_repeat('b',24)]=['name'=>str_repeat('W',30),'previous'=>[]];
$revision=\App\Services\FreightBulkinessUnitCatalog::revision($rows);
$id=$state==='edit'?'ldm':'';$name=$id!==''?$rows[$id]['name']:'';
$error=$state==='error'?'Bitte eine Einheit eingeben.':'';$fieldError=$error!=='';
require dirname(__DIR__,2).'/app/Views/settings/bulkiness-units.php';
