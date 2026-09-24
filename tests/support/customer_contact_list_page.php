<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function page_start(string $title,string $subtitle=''): void { echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1>'; }
function page_end(): void { echo '</main></body></html>'; }
function wenzel_admin_pagination_controls(array $pagination): string {return '';}
$contactTotal=0;$pagination=[];$contacts=$contacts??[];$error='';$addressBookContext=$addressBookContext??[];
require __DIR__.'/../../app/Views/customer-contacts/index.php';
