<?php
declare(strict_types=1);
require __DIR__.'/support/offer_trash_bootstrap.php';
use App\Services\PriceAdjustmentService as Prices;
foreach(['1.234,50 €'=>1234.5,'€ -12,5'=>-12.5,'12.25'=>12.25,'1,234.50'=>1.2345,''=>null,'auf Anfrage'=>null,'-'=>null]as$raw=>$expected)trashSame($expected,Prices::parse((string)$raw),'Legacy price parsing');
$input=['title'=>'Größe & Süd','price'=>'€ 10,00','summe'=>20,'nested'=>['preis'=>'12,50 €','quantity'=>4,'text'=>'auf Anfrage'],'table'=>[['20,00','100','Ja','10 %']]];
$changed=99;$out=json_decode(Prices::applyJson(json_encode($input,JSON_UNESCAPED_UNICODE),10,2,$changed),true);
trashSame(4,$changed,'Count only adjusted price-like values');trashSame('€ 11,00',$out['price'],'Euro prefix');trashSame(22,$out['summe'],'Numeric price');trashSame('13,75 €',$out['nested']['preis'],'Euro suffix');trashSame(['22,00','100','Ja','10 %'],$out['table'][0],'Decimal table value adjusted; integer and percent text unchanged');trashSame('Größe & Süd',$out['title'],'UTF-8 text preserved');trashSame(4,$out['nested']['quantity'],'Quantities unchanged');
foreach([null,'','{invalid','"12,50"','0','{"title":"Österreich"}']as$json){$changed=10;trashSame($json,Prices::applyJson($json,10,2,$changed),'Invalid/scalar/unmodified JSON retained byte for byte');trashSame(0,$changed,'No changes counted');}
trashSame(-10.0,Prices::adjust(10,-200,2),'Negative adjustments');trashSame(1.235,Prices::adjust(1.23456,0,3),'Rounding');
echo "offer price adjustment service test passed\n";
