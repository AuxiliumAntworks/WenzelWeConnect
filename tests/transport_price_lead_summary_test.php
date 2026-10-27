<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/Helpers/helpers.php';
$view=new App\Views\ViewRenderer();
$render=static fn(?array $row):string=>$view->render('leads/transport-price-summary',['transportPrice'=>$row]);
if($render(null)!=='')throw new RuntimeException('Unrelated lead displays price section');
$row=['price_eur'=>'0.00','internal_order_number'=>'0','updated_by'=>7,'updated_by_name'=>'Test <script>bad()</script>','updated_at'=>'2026-10-23 13:10:00'];
$html=$render($row);
foreach(['0,00 €','>0<','&lt;script&gt;','23.10.2026 13:10','data-transport-price-summary'] as $text)if(!str_contains($html,$text))throw new RuntimeException('Missing '.$text);
if(str_contains($html,'<script>'))throw new RuntimeException('Unescaped actor');
$row['price_eur']=null;$row['internal_order_number']='<img src=x onerror=bad()>';$row['updated_by_name']='';$row['updated_at']=null;
$html=$render($row);
foreach(['Nicht angegeben','Benutzer #7','Nicht bekannt','&lt;img'] as $text)if(!str_contains($html,$text))throw new RuntimeException('Missing '.$text);
echo "PASS: empty/unrelated, zero price/number, escaping, deleted actor fallback, timestamp\n";
