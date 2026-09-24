<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/bootstrap.php';
function page_start(string $title,string $subtitle='',bool $compact=false):void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header'.($compact?' wc-page-header--compact':'').'"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Einstellungen</div><h1 class="wc-page-header__title">'.e($title).'</h1></div><div class="wc-page-header__actions"><a class="uk-button uk-button-default" href="/system/settings/offers">Zurück zu den Einstellungen</a></div></header>';
}
function page_end():void {echo '</main></body></html>';}
function alert_saved():void {}
$tenants=[['id'=>0,'name'=>'Grundwert'],['id'=>1,'name'=>'GlobalMind'],['id'=>2,'name'=>'WeCombi'],['id'=>3,'name'=>'Wenzel Logistics GmbH']];
$tenant=3;$tenantName='Wenzel Logistics GmbH';$paymentTermsDays=30;$invoiceCycleDays=30;$fields=['context'=>'test','signature'=>'test'];
if (($argv[1] ?? '') === 'base') { $tenant=0; $tenantName='Grundwert'; }
$inherited=false;
require dirname(__DIR__,2).'/app/Views/system/customer-defaults.php';
