<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/bootstrap.php';
function page_start(string $title,string $subtitle='',bool $compact=false):void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header'.($compact?' wc-page-header--compact':'').'"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Einstellungen</div><h1 class="wc-page-header__title">'.e($title).'</h1></div><div class="wc-page-header__actions"><a class="uk-button uk-button-default" href="/system/settings/offers">Zurück zu den Einstellungen</a></div></header>';
}
function page_end():void {echo '</main></body></html>';}
function alert_saved():void {}
$id=(int)($argv[1]??0);$error='';$submitted=null;
$panel=['target'=>['id'=>$id,'name'=>'','code'=>'','entry_domain'=>'','revision'=>0],'tenants'=>[],'history'=>[]];
$fields=['context'=>'fixture','signature'=>'fixture'];
$templates=[['id'=>1,'name'=>'Wenzel – Grundkonfiguration','captured_at'=>'2026-09-23 12:00:00','values'=>['customer_defaults'=>['customer_default_payment_terms_days'=>14,'customer_default_invoice_cycle_days'=>30]]]];
require dirname(__DIR__,2).'/app/Views/tenancy/registry.php';
