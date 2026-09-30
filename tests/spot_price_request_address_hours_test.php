<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\SpotPriceRequestService as S;
use App\Services\SpotPriceRequestRenderer as R;
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function checkHours(bool $ok): void { if (!$ok) throw new RuntimeException('Address hours regression'); }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,status TEXT,default_loading_schedule_json TEXT,default_loading_note TEXT)');
$pdo->exec('CREATE TABLE customer_addresses (id INTEGER PRIMARY KEY,customer_id INTEGER,address_type TEXT,label TEXT,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,is_default INTEGER,default_loading_schedule_json TEXT,default_loading_note TEXT)');
$pdo->exec("INSERT INTO customers VALUES (1,'Firma A','1','Straße 1','1010','Wien','AT','active',NULL,'Tor 2'),(2,'Firma B','2','Straße 2','4020','Linz','AT','active',NULL,'Fremd')");
$pdo->exec("INSERT INTO customer_addresses VALUES (11,1,'branch','Lager','Lager A','Straße 3','1020','Wien','AT',0,NULL,'Anmelden'),(12,1,'branch','Ohne Zeiten','Lager B','Straße 4','1030','Wien','AT',0,NULL,NULL),(21,2,'branch','Fremd','Fremd','Straße 5','4040','Linz','AT',0,NULL,'Fremd')");
$pdo->prepare('UPDATE customer_addresses SET default_loading_schedule_json=? WHERE id=11')->execute(['{"mon":[{"from":"08:00","to":"12:00"},{"from":"13:00","to":"16:00"}]}']);
$items=S::customerMasterAddresses($pdo,1);
checkHours(count($items)===3);
$indexed=array_column($items,null,'name');
checkHours($indexed['Firma A']['loading_schedule_hint']==='Tor 2');
checkHours($indexed['Lager A']['loading_schedule_hint']==="Montag: 08:00–12:00, 13:00–16:00 Uhr\nAnmelden");
checkHours($indexed['Lager B']['loading_schedule_hint']==='');
checkHours(S::customerMasterAddresses($pdo,0)===[]);
$stop=S::stopNormalize($indexed['Lager A']);
$stop['loading_schedule_hint'].="\n<script>alert(1)</script>";
foreach (['ltl','piecegut','ftl'] as $type) {
    $_POST=['spot_request_type'=>$type,'spot_request_price_mode'=>'total', 'spot_request_'.($type==='ftl'?'ftl':'ltl').'_relations'=>[['sender_stops'=>[$stop], 'recipient_stops'=>[$stop], 'quantity'=>'1', 'positions'=>[['quantity'=>'1','loading_unit_code'=>'EUR']]]]];
    $payload=S::payloadFromPost([]);
    checkHours($payload['relations'][0]['recipient_stops'][0]['loading_schedule_hint']===$stop['loading_schedule_hint']);
    $mailMap=S::mailTemplateMap(['id'=>16],$payload,[]);
    checkHours(str_contains($mailMap['{price_request.summary}'],'Gewünschte Preisart: Gesamtpreis'));
    checkHours(str_contains($mailMap['{price_request.summary}'],'Ladezeiten') && str_contains($mailMap['{price_request.summary}'],'Entladezeiten'));
    checkHours(str_contains($mailMap['{price_request.summary}'],'08:00–12:00, 13:00–16:00'));
    foreach ([R::detailTransportHtml($payload),R::emailSummaryHtml($payload)] as $html) {
        checkHours(str_contains($html,'08:00–12:00, 13:00–16:00'));
        if (str_contains($html, 'Gewünschte Preisart')) checkHours(str_contains($html, 'Gesamtpreis'));
        checkHours(str_contains($html,'&lt;script&gt;') && !str_contains($html,'<script>'));
    }
}
checkHours(!str_contains(S::stopsCompactLabel([$stop], []),'08:00'));
checkHours(str_contains(R::detailMetaHtml(['payload'=>$payload]), 'Gesamtpreis'));
$modeHtml=(new App\Views\ViewRenderer())->render('offers/price-request-mode',['requestedPriceMode'=>'total']);
checkHours(str_contains($modeHtml, 'value="total" selected'));

echo "spot price request address hours tests passed\n";
