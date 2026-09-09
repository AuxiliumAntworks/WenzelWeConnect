<?php
declare(strict_types=1);
require __DIR__.'/customer_list_bootstrap.php';
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';}
function page_end():void {echo '</main></body></html>';}
function status_label(string $status):string{return e($status);}
function wenzel_truncated_tooltip_html(string $text):string{return e($text);}
parse_str($argv[1]??'',$_GET);
$pdo=customerListFixture();
$data=App\Services\CustomerListService::data($pdo,$_GET);
echo (new App\Views\ViewRenderer())->render('customers/index',$data+['canViewCreationLog'=>false]);
