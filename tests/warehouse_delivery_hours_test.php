<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($path))require_once $path;}});
function checkHours(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$old=App\Services\WarehouseDeliveryHours::locationsFromJson('[{"name":"Lager Werndorf","order_email":"lager@example.invalid"}]');
checkHours($old[0]['delivery_hours']['mon']===null && $old[0]['order_email']==='lager@example.invalid','Legacy location lost values.');
$hours=['mon'=>[['from'=>'13:00','to'=>'16:00'],['from'=>'07:00','to'=>'12:00']],'tue'=>[],'wed'=>null,'thu'=>null,'fri'=>[['from'=>'08:30','to'=>'12:15']]];
$rows=App\Services\WarehouseDeliveryHours::fromPayload(json_encode([['name'=>'Lager Werndorf','order_email'=>'lager@example.invalid','order_email_name'=>'','delivery_hours'=>$hours]],JSON_THROW_ON_ERROR));
checkHours($rows[0]['delivery_hours']['mon'][0]['from']==='07:00' && $rows[0]['delivery_hours']['tue']===[] && $rows[0]['delivery_hours']['wed']===null,'Day states or chronological order lost.');
foreach([
    ['mon'=>[['from'=>'09:00','to'=>'11:00'],['from'=>'10:00','to'=>'12:00']]],
    ['mon'=>[['from'=>'12:00','to'=>'12:00']]],
    ['sat'=>[]],
] as $bad){try{App\Services\WarehouseDeliveryHours::normalize($bad);throw new RuntimeException('Invalid hours accepted.');}catch(InvalidArgumentException){}}
try{App\Services\WarehouseDeliveryHours::fromPayload('[{"name":"Lager","order_email":"","order_email_name":""},{"name":"lager","order_email":"","order_email_name":""}]');throw new RuntimeException('Duplicate location accepted.');}catch(InvalidArgumentException){}
echo "Warehouse delivery hours: legacy, weekday states, windows and validation passed.\n";

$address=['street'=>'  Musterstraße 12/3  ','postal_code'=>'00123','city'=>'Groß Sankt Florian'];
$location=['name'=>'Adresse & Lager','order_email'=>'','order_email_name'=>'','delivery_hours'=>$hours]+$address;
$rows=App\Services\WarehouseDeliveryHours::fromPayload(json_encode([$location],JSON_THROW_ON_ERROR));
checkHours($rows[0]['street']==='Musterstraße 12/3' && $rows[0]['postal_code']==='00123' && $rows[0]['city']===$address['city'],'Address normalization lost text or leading zero.');
checkHours(App\Services\WarehouseDeliveryHours::locationsFromJson(json_encode($rows,JSON_THROW_ON_ERROR))===$rows,'Address JSON roundtrip failed.');
$oldPayload=array_diff_key($location,$address);
checkHours(App\Services\WarehouseDeliveryHours::fromPayload(json_encode([$oldPayload],JSON_THROW_ON_ERROR),$rows)[0]['street']===$rows[0]['street'],'Old JSON form erased address.');
$clear=$oldPayload+['street'=>'','postal_code'=>'','city'=>''];
checkHours(App\Services\WarehouseDeliveryHours::fromPayload(json_encode([$clear],JSON_THROW_ON_ERROR),$rows)[0]['street']==='','Explicit clearing failed.');
foreach ([null,[],123,str_repeat('x',1001),"Bad\nStreet","Bad\0Street"] as $invalid) {
    try { App\Services\WarehouseDeliveryHours::fromPayload(json_encode([array_replace($location,['street'=>$invalid])],JSON_THROW_ON_ERROR)); throw new RuntimeException('Invalid address accepted.'); }
    catch (InvalidArgumentException) {}
}
checkHours($old[0]['street']==='' && $old[0]['postal_code']==='' && $old[0]['city']==='', 'Legacy empty address defaults failed.');
echo "Warehouse address: roundtrip, old forms, optional/clearing, leading zero and invalid input passed.\n";

function selected(mixed $a,mixed $b): string {return (string)$a===(string)$b ? ' selected' : '';}
function e(mixed $value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$location=$rows[0];$location['street']='Test "Adresse" <script>alert(1)</script> & Straße';$index=0;$externalLocation=false;
ob_start();require dirname(__DIR__).'/app/Views/settings/warehouse-location-card.php';$html=ob_get_clean();
checkHours(!str_contains($html,'<script>') && str_contains($html,'&lt;script&gt;'),'Address was not escaped in view.');
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($dom);
checkHours($xpath->query('//input[@data-location-field="street"]')->item(0)->getAttribute('value')===$location['street'],'Escaping changed the address value.');
echo "Warehouse address view: quotes, Unicode and HTML-like text safely roundtrip.\n";

$withCountry=array_replace($location,['country_code'=>' at ']);
$countryRows=App\Services\WarehouseDeliveryHours::fromPayload(json_encode([$withCountry],JSON_THROW_ON_ERROR));
checkHours($countryRows[0]['country_code']==='AT','Country not stored as normalized ISO code.');
checkHours(App\Services\WarehouseDeliveryHours::locationsFromJson(json_encode($countryRows,JSON_THROW_ON_ERROR))[0]['country_code']==='AT','Country reload failed.');
$legacyCountry=$location;unset($legacyCountry['country_code']);
checkHours(App\Services\WarehouseDeliveryHours::fromPayload(json_encode([$legacyCountry],JSON_THROW_ON_ERROR),$countryRows)[0]['country_code']==='AT','Old form erased country.');
foreach(['AUT','Österreich','<b>',[],null,1] as $badCountry){try{App\Services\WarehouseDeliveryHours::addressFields(['country_code'=>$badCountry]);throw new RuntimeException('Invalid country accepted.');}catch(InvalidArgumentException){}}
echo "Warehouse country: ISO normalization, reload, legacy forms and validation passed.\n";
