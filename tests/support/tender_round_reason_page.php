<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="fixture">';}
function checked(bool $v):string{return $v?' checked':'';}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';}
function page_end():void{echo '</main></body></html>';}
$rows=[];
foreach(App\Services\TenderCatalogService::statusDefaults() as $code=>$row)$rows[]=$row+['code'=>$code,'is_active'=>1];
$protectedCodes=array_column($rows,'code');
$reasonRows=App\Services\TenderRoundReasonService::defaults();$reasonError='';$reasonInput=[];$canEditReasons=empty($_GET['reader']);
if(isset($_GET['long']))$reasonRows[1]['name']=str_repeat('Lange Bezeichnung ',9);
if(isset($_GET['error'])){$reasonError='Diese Bezeichnung ist bereits vorhanden.';$reasonInput=['reason_name'=>['Neue Verhandlungsrunde','Neue Verhandlungsrunde'],'reason_code'=>['negotiation','conditions'],'reason_sort'=>['10','20'],'reason_active'=>[0=>'1',1=>'1']];}
require __DIR__.'/../../app/Views/settings/tender-statuses.php';
