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
    $detail = R::detailTransportHtml($payload);
    checkHours(str_contains($detail, '<th scope="row">Montag</th><td>08:00–12:00, 13:00–16:00 Uhr</td>'));
    checkHours(str_contains($detail, 'aria-label="Ladezeiten"') && str_contains($detail, 'aria-label="Entladezeiten"'));
    checkHours(str_contains($detail, '<div>1020 Wien</div>') && str_contains($detail, '<div>Österreich</div>'));
    checkHours(str_contains($detail, 'class="w-pr-stop-hint">Anmelden</td>'));
}
$view = new App\Views\ViewRenderer();
$manualHint = "Dienstag: 06:00–13:00 Uhr\nDonnerstag: 08:00–12:00, 13:00–16:00 Uhr\nTor <3> & Anmeldung\n</textarea><script>alert(1)</script>";
foreach (['ltl', 'piecegut', 'ftl'] as $type) {
    $base = 'spot_request_'.($type === 'ftl' ? 'ftl' : 'ltl').'_relations';
    $manualStop = S::stopNormalize(['name'=>'Manuelle Adresse', 'city'=>'Wien', 'country'=>'AT', 'loading_schedule_hint'=>$manualHint]);
    $_POST = ['spot_request_type'=>$type, 'spot_request_price_mode'=>'total', $base=>[
        ['sender_stops'=>[$manualStop], 'recipient_stops'=>[S::stopNormalize(['name'=>'Ohne Zeiten', 'city'=>'Linz'])], 'quantity'=>'1', 'positions'=>[['quantity'=>'1','loading_unit_code'=>'EUR']]],
    ]];
    $manualPayload = S::payloadFromPost([]);
    $restored = S::formRelations(json_decode(json_encode($manualPayload), true), $type);
    checkHours($restored[0]['sender_stops'][0]['loading_schedule_hint'] === $manualHint);
    checkHours($restored[0]['recipient_stops'][0]['loading_schedule_hint'] === '');
    foreach (['sender', 'recipient'] as $side) {
        $savedStop = $restored[0][$side.'_stops'][0];
        $fieldName = $base.'[0]['.$side.'_stops][0]';
        $editor = $view->render('offers/price-request-address-hours', ['stop'=>$savedStop, 'side'=>$side, 'name'=>$fieldName]);
        $editorDom = new DOMDocument();
        @$editorDom->loadHTML('<?xml encoding="UTF-8">'.$editor);
        $fields = $editorDom->getElementsByTagName('textarea');
        checkHours($fields->length === 1 && $fields->item(0)->textContent === $savedStop['loading_schedule_hint']);
        checkHours($fields->item(0)->getAttribute('name') === $fieldName.'[loading_schedule_hint]');
        checkHours(!$fields->item(0)->hasAttribute('required') && !$fields->item(0)->hasAttribute('readonly'));
        checkHours(!str_contains($editor, '<script>') && !str_contains($editor, ' hidden'));
    }
    foreach ([R::detailTransportHtml($manualPayload), R::emailSummaryHtml($manualPayload)] as $output) {
        checkHours(str_contains($output, '06:00–13:00 Uhr') && str_contains($output, 'Tor &lt;3&gt; &amp; Anmeldung'));
        checkHours(!str_contains($output, '<script>'));
    }
}
$multiple = $view->render('offers/price-request-stops', [
    'senderStops'=>[$stop, S::stopNormalize(['name'=>'Zweites Lager <Test>','country'=>'DE','city'=>'Berlin'])],
    'recipientStops'=>[],
]);
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">'.$multiple);
$xpath = new DOMXPath($dom);
checkHours($xpath->query('//article')->length === 2);
checkHours($xpath->query('//article[1]//table')->length === 1);
checkHours($xpath->query('//article[2]//table')->length === 0);
checkHours(str_contains($multiple, 'Abholstelle 2') && str_contains($multiple, 'Zweites Lager &lt;Test&gt;'));
checkHours(str_contains($multiple, 'Keine Zeiten hinterlegt.') && str_contains($multiple, 'Keine Adresse angegeben.'));
checkHours(str_contains($multiple, '<div>Deutschland</div>'));
$legacy = R::detailTransportHtml(['type'=>'ftl','relations'=>[['sender_name'=>'Altadresse','sender_country'=>'AT','sender_zip'=>'8740','sender_city'=>'Zeltweg']]]);
checkHours(str_contains($legacy, 'Altadresse') && str_contains($legacy, '<div>8740 Zeltweg</div>'));
checkHours(!str_contains(S::stopsCompactLabel([$stop], []),'08:00'));
checkHours(str_contains(R::detailMetaHtml(['payload'=>$payload]), 'Gesamtpreis'));
$modeHtml=(new App\Views\ViewRenderer())->render('offers/price-request-mode',['requestedPriceMode'=>'total']);
checkHours(str_contains($modeHtml, 'value="total" selected'));

echo "spot price request address hours tests passed\n";
