<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function page_start(string $title, string $subtitle=''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/assets/admin/dropdown.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></header>';
}
function page_end(): void {echo '</main></body></html>';}
$base=App\Tenancy\TenantDesignCatalog::defaults();
$base['logo']=App\Tenancy\TenantDesignCatalog::logo('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="40"><rect width="100" height="40" fill="#123456"/></svg>','image/svg+xml');
$base['admin_brand_title']='Grundwert';
$scope=isset($_GET['base'])?0:(int)($_GET['scope']??2);
$own=$scope===0?$base:['color_primary'=>'#123456','admin_brand_title'=>'Musterunternehmen mit sehr langer Firmenbezeichnung Österreich GmbH'];
if(isset($_GET['empty']))$own=[];
$panel=['base'=>$base,'own'=>$own,'effective'=>array_replace($base,$own),'target'=>['can_write'=>!isset($_GET['readonly']),'name'=>$scope===0?'Grundwert':'Musterunternehmen mit sehr langer Firmenbezeichnung Österreich GmbH'],'contexts'=>[['scope_id'=>0,'name'=>'Grundwert'],['scope_id'=>1,'name'=>'Wenzel'],['scope_id'=>2,'name'=>'Musterunternehmen mit sehr langer Firmenbezeichnung Österreich GmbH']],'history'=>[]];
$effective=$panel['effective'];$fields=[];$draft=null;$draftId='';$mode=(string)($_GET['mode']??'edit');
if(isset($_GET['patterns'])||($_GET['mode']??'')==='patterns') {
    $settings=$effective;
    $tokens=[['label'=>'Primärfarbe','key'=>'color_primary','value'=>$effective['color_primary'],'role'=>'primary']];
    $actionColors=['positive'=>'#82BC21','review'=>'#FBBA02','negative'=>'#D93025'];
    $tabDesign=['style'=>'modern','alignment'=>'left','size'=>'standard'];
    $tenantDesign=compact('panel','scope','draft','draftId')+['mode'=>'patterns','patternsOnly'=>true,'canEditDesign'=>true];
    require __DIR__.'/../../app/Views/settings/design-patterns.php';
} elseif(isset($_GET['pdf'])||($_GET['mode']??'')==='pdf') {
    require __DIR__.'/../../app/Views/tenancy/design-pdf.php';
} else {
    require __DIR__.'/../../app/Views/tenancy/design.php';
}
