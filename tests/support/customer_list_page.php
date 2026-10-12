<?php
declare(strict_types=1);
require __DIR__.'/customer_list_bootstrap.php';
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/offer-pane.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script><script src="/assets/admin/tag-picker.js" defer></script><script src="/assets/admin/country-select.js" defer></script><script src="/assets/admin/company-picker.js" defer></script><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Kunden</div><h1 class="wc-page-header__title">'.e($title).'</h1><p class="wc-page-header__subtitle">'.e($subtitle).'</p></div></header>';}
function page_end():void {echo '</main><script src="/assets/admin/offer-pane.js"></script><script src="/assets/admin/row-link.js"></script></body></html>';}
function status_label(string $status):string{return e($status);}
function wenzel_truncated_tooltip_html(string $text):string{return e($text);}
parse_str($argv[1]??'',$_GET);
$pdo=($argv[2] ?? '') === 'addresses' ? customerAddressListFixture() : customerListFixture();
$data=App\Services\CustomerListService::data($pdo,$_GET);
echo (new App\Views\ViewRenderer())->render('customers/index',$data+['canViewCreationLog'=>true]);
