<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void {
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';
}
function page_end():void {echo '</main></body></html>';}
$tenant=2;$tenants=[['id'=>1,'name'=>'Eins'],['id'=>2,'name'=>'Zwei']];$panel=['target'=>$tenants[1]];
$catalog=['tools'=>['label'=>'Tools','sections'=>[''=>[['/system/tools/fuel-table','Treibstofftabelle','bolt'],['/system/tools/route-distance','Entfernungsberechnung','world']]]]];
$entries=App\Tenancy\TenantMenuStructure::entries($catalog);$values=[];$navigation=$catalog;$fields=['context'=>'fixture','signature'=>'fixture'];$preview=($argv[1]??'')==='preview';$id='draft-fixture';
require dirname(__DIR__,2).'/app/Views/tenancy/menu.php';
