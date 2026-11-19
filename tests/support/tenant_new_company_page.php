<?php
declare(strict_types=1);
// Vorschau der Firmendaten-Seite für tenant_new_company_browser_test.js (Nutzerauftrag 16.11.2026).
require dirname(__DIR__,2).'/app/bootstrap.php';
function page_start(string $title,string $subtitle='',bool $compact=false):void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Einstellungen</div><h1 class="wc-page-header__title">'.e($title).'</h1></div></header>';
}
function page_end():void {echo '</main></body></html>';}
function alert_saved():void {}
function selected($a,$b):string {return (string)$a===(string)$b?' selected':'';}
$state=(string)($argv[1]??'empty');
$tenant=2;$tenants=[['id'=>1,'name'=>'Wenzel'],['id'=>2,'name'=>'GlobalMind'],['id'=>3,'name'=>'WeCombi']];
$profile=['name'=>'GlobalMind'];$central=array_fill_keys(\App\Tenancy\TenantCompanyContacts::CENTRAL,'');$central['company_name']='GlobalMind';
$branches=[array_fill_keys(\App\Tenancy\TenantCompanyContacts::BRANCH,'')];
$offerCompanies=$state==='owned'?[['id'=>4,'name'=>'GlobalMind Logistik GmbH mit einem sehr langen Firmennamen zur Umbruchprüfung','number_prefix'=>'GM','is_active'=>1]]:[];
$pdfSettings=['title'=>'Firmenkontakt','page_break_mode'=>'none'];$countryOptions=['AT'=>'Österreich'];
$fields=['context'=>'test','signature'=>'test'];
$companyPrefixes=['WEC','WEL','WER'];$companyScopes=\App\Tenancy\TenantCompanyContacts::COMPANY_SCOPES;
$newCompany=['name'=>'','prefix'=>'','scope'=>'all'];$newCompanyError=null;
if($state==='error'){$newCompany=['name'=>'GlobalMind GmbH','prefix'=>'WEL','scope'=>'intermodal'];$newCompanyError=['field'=>'prefix','message'=>'Das Präfix „WEL“ ist bereits vergeben.'];}
require dirname(__DIR__,2).'/app/Views/settings/company-contact.php';
