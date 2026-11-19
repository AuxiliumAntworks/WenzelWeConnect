<?php
declare(strict_types=1);
// Vorschau der Firmendatenseite mit Grafiken am Bausteinende (Nutzerauftrag 12.11.2026); synthetische Daten.
require dirname(__DIR__,2).'/app/bootstrap.php';
function page_start(string $title,string $subtitle='',bool $compact=false):void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script><script src="/assets/admin/file-picker.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header'.($compact?' wc-page-header--compact':'').'"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Einstellungen</div><h1 class="wc-page-header__title">'.e($title).'</h1></div><div class="wc-page-header__actions"><a class="uk-button uk-button-default" href="/system/settings/offers">Zurück zu den Einstellungen</a></div></header>';
}
function page_end():void {echo '</main></body></html>';}
function alert_saved():void {}
function selected($a,$b):string {return (string)$a===(string)$b?' selected':'';}
$tenant=1;$tenants=[['id'=>1,'name'=>'Wenzel'],['id'=>2,'name'=>'Other']];
$profile=['name'=>'Wenzel'];$central=array_fill_keys(\App\Tenancy\TenantCompanyContacts::CENTRAL,'');
$central['company_name']='Wenzel Test';$central['country']='Österreich';
$branches=[array_fill_keys(\App\Tenancy\TenantCompanyContacts::BRANCH,'')];$offerCompanies=[];
$pdfSettings=['title'=>'Firmenkontakt','page_break_mode'=>'none'];$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];
$fields=['context'=>'test','signature'=>'test'];
$graphicsReady=getenv('GRAPHICS_READY')!=='0';
$graphics=getenv('GRAPHICS_EMPTY')==='1'?[]:[
 ['id'=>7,'file_name'=>'ISO-9001-Zertifikat.svg','mime_type'=>'image/svg+xml','file_size'=>18432,'sha256'=>str_repeat('a',64),'width_percent'=>40,'sort_order'=>1],
 ['id'=>8,'file_name'=>'Sehr-langer-Dateiname-fuer-die-Zertifizierungsurkunde-der-Wenzel-Logistics-GmbH-Standort-Werndorf-2026-final-freigegeben.pdf','mime_type'=>'application/pdf','file_size'=>1048576,'sha256'=>str_repeat('b',64),'width_percent'=>100,'sort_order'=>2],
];
require dirname(__DIR__,2).'/app/Views/settings/company-contact.php';
