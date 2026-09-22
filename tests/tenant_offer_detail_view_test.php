<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void { echo '<h1>'.e($title).'</h1>'; }
function page_end():void {}
$tenant=['name'=>'Synthetic tenant'];$tenantId=1;$listPath='/system/offers';
$offer=['offer_number'=>'TEST','title'=>'<script>bad()</script>','customer_name'=>'Customer','main_customer_number'=>'001','project_name'=>null,'status'=>'draft','offer_date'=>null,'valid_until'=>null,'currency'=>'EUR'];
$blocks=[['title'=>'<script>bad()</script>']];
$freight=[['route_label'=>'<img src=x onerror=bad()>','from_text'=>'From','to_text'=>'To','pallet_count'=>2,'quantity'=>2,'net_price'=>10,'net_total'=>20]];
$comments=['allowed'=>true,'rows'=>[['created_at'=>'2026-09-21 10:00:00','created_by'=>1,'text'=>'<img src=x onerror=bad()>']],'more'=>true];
$items=[];
foreach(['position','text','subtotal','optional'] as $type) {
    $items[]=['item_type'=>$type,'title'=>'<img src=x onerror=bad()>','description'=>"<script>bad()</script>\nSecond line",'quantity'=>'2.500','unit'=>'Stk.','unit_price'=>'10.00','discount_percent'=>'0','tax_rate'=>'20','net_total'=>'25.00','is_optional'=>$type==='optional'];
}
ob_start();require dirname(__DIR__).'/app/Views/tenancy/offer-detail.php';$html=ob_get_clean();
foreach(['&lt;script&gt;','&lt;img','2,500 Stk.','10,00 EUR','25,00 EUR','Optionale Position','Zwischensumme','/system/offers?tenant=1','data-label="Position"','data-label="Route"','20,00 EUR','Angebotsbausteine','Frachtpositionen'] as $expected) {
    if(!str_contains($html,$expected))throw new RuntimeException('Missing escaped/formatted detail: '.$expected);
}
foreach(['<script>','<img src=x','/system/offers/edit','/system/offers/pdf','<form'] as $forbidden) {
    if(str_contains($html,$forbidden))throw new RuntimeException('Unexpected active detail content: '.$forbidden);
}
$items=[];$blocks=[];$freight=[];$comments=['allowed'=>false,'rows'=>[],'more'=>false];ob_start();require dirname(__DIR__).'/app/Views/tenancy/offer-detail.php';$empty=ob_get_clean();
if(!str_contains($empty,'Kommentare nicht freigegeben') || !str_contains($empty,'Keine gespeicherten Positionen'))throw new RuntimeException('Empty detail state missing');
echo "PASS: detail text escaping, price/quantity formatting, position types, empty state, responsive labels and tenant return link\n";
