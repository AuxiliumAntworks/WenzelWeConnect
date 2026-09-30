<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferLoadingImportAiService as Service;
function loadingCheck(bool $value, string $message): void { if (!$value) { throw new RuntimeException($message); } }
function loadingFails(callable $fn, int $code): void {
    try { $fn(); } catch (InvalidArgumentException|RuntimeException $e) { loadingCheck($e->getCode() === $code, $e->getMessage()); return; }
    throw new RuntimeException('Expected failure');
}
$config = ['enabled'=>true,'api_key'=>'synthetic-key','model'=>'test-model'];
$catalog = ['EUR'=>'Europalette','EWP'=>'Einwegpalette','BUND'=>'Bund','LDM'=>'Lademeter','STELL'=>'Stellplatz'];
$address = ['name'=>'Testkunde','street'=>'Teststraße 1','country'=>'AT','zip'=>'8740','city'=>'Zeltweg'];
$stop = ['name'=>'','street'=>'','country'=>'','zip'=>'','city'=>'','customer_address_index'=>null];
$row = ['quantity'=>1,'length_cm'=>null,'width_cm'=>null,'height_cm'=>null,'weight_kg'=>null,'loading_unit_code'=>'','description'=>'','source'=>'','warning'=>''];
$reply = static fn($data) => ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($data)]]]]];
// Synthetic model replies: verify the integration contract and normalized values, not live model accuracy.
$cases = [
    ['Von Zeltweg Nach D-14774 Brandenburg an der Havel 7 ldm // 4 to Die ldm müssen durchgehend sein', [['quantity'=>7,'loading_unit_code'=>'LDM','weight_kg'=>4000,'description'=>'Die ldm müssen durchgehend sein']]],
    ["- 1x 120*80*70cm - 40 kg\n- 1x 120*80*180cm - 72 kg", [['length_cm'=>120,'width_cm'=>80,'height_cm'=>70,'weight_kg'=>40],['length_cm'=>120,'width_cm'=>80,'height_cm'=>180,'weight_kg'=>72]]],
    ["2x EU Pal 1200x800x1600 mm - je 62kg\n1x EU Pal 1200x800x2100 mm - 75 kg", [['quantity'=>2,'loading_unit_code'=>'EUR','length_cm'=>120,'width_cm'=>80,'height_cm'=>160,'weight_kg'=>124],['loading_unit_code'=>'EUR','length_cm'=>120,'width_cm'=>80,'height_cm'=>210,'weight_kg'=>75]]],
    ["2x 1200x800x1150 mm\nGesamtgewicht ca. 102 kg", [['quantity'=>2,'length_cm'=>120,'width_cm'=>80,'height_cm'=>115,'weight_kg'=>102,'description'=>'Gesamtgewicht ca. 102 kg']]],
    ['1 Bund, 4750 x 200 x 200 mm, 300 kg', [['loading_unit_code'=>'BUND','length_cm'=>475,'width_cm'=>20,'height_cm'=>20,'weight_kg'=>300]]],
    ["1 EWP 60x36x40 cm\n41 kg", [['loading_unit_code'=>'EWP','length_cm'=>60,'width_cm'=>36,'height_cm'=>40,'weight_kg'=>41]]],
    ['3 Stellplätze (120x80x240 cm) – Gesamtgewicht: ca. 510 kg', [['quantity'=>3,'loading_unit_code'=>'STELL','length_cm'=>120,'width_cm'=>80,'height_cm'=>240,'weight_kg'=>510,'description'=>'Gesamtgewicht ca. 510 kg']]],
];
foreach ($cases as [$text,$rows]) {
    $data = ['rows'=>array_map(fn($r)=>array_replace($row,$r),$rows),'sender'=>$stop,'recipient'=>$stop,'warning'=>''];
    if (str_starts_with($text, 'Von')) {
        $data['sender'] = array_replace($stop,['city'=>'Zeltweg','customer_address_index'=>0]);
        $data['recipient'] = array_replace($stop,['country'=>'DE','zip'=>'14774','city'=>'Brandenburg an der Havel']);
    }
    $service = new Service(function($payload,$key) use ($reply,$data,$text): array {
        loadingCheck($key === 'synthetic-key' && $payload['store'] === false && $payload['model'] === 'test-model', 'Configuration');
        loadingCheck(!isset($payload['tools']) && $payload['text']['format']['strict'] === true, 'Schema/tools');
        $input = json_decode($payload['input'][0]['content'],true);
        loadingCheck($input['mail_text'] === $text && !isset($input['customer_addresses'][0]['email']), 'Minimal input');
        loadingCheck(!str_contains($payload['instructions'],'CONTACT RULE'), 'Contact rules leaked');
        return $reply($data);
    }, $config);
    $result = $service->extract($text,$catalog,[$address+['email'=>'private@example.test']]);
    foreach ($rows as $i=>$expected) foreach ($expected as $key=>$value) loadingCheck($result['rows'][$i][$key] === (string)$value, 'Case mismatch '.$text.' '.$key);
    if (str_starts_with($text, 'Von')) {
        loadingCheck($result['sender']['customer_matched'] && $result['sender']['name'] === 'Testkunde' && $result['sender']['zip'] === '8740', 'Customer not resolved');
        loadingCheck($result['recipient']['country'] === 'DE' && !$result['recipient']['customer_matched'], 'Recipient changed');
    }
}
$data = ['rows'=>[$row],'sender'=>array_replace($stop,['city'=>'Zeltweg','customer_address_index'=>0]),'recipient'=>$stop,'warning'=>''];
$extract = static fn($data,$addresses=[]) => (new Service(fn()=>$reply($data),$config))->extract('Text',$catalog,$addresses);
loadingCheck(!$extract($data,[$address,$address])['sender']['customer_matched'], 'Ambiguous address selected');
$conflict = $data; $conflict['sender']['name'] = 'Fremdfirma';
loadingCheck(!$extract($conflict,[$address])['sender']['customer_matched'], 'Foreign company overwritten');
$conflict['sender']['name']='';$conflict['sender']['country']='DE';
loadingCheck(!$extract($conflict,[$address])['sender']['customer_matched'], 'Contradictory country overwritten');
$unknown=$data;$unknown['rows'][0]['loading_unit_code']='UNKNOWN';
loadingCheck($extract($unknown)['rows'][0]['loading_unit_code'] === '', 'Unknown catalog code accepted');
foreach (['quantity'=>-1,'weight_kg'=>'102','height_cm'=>[], 'length_cm'=>0.001] as $key=>$value) {
    $bad=$data;$bad['rows'][0][$key]=$value;loadingFails(fn()=>$extract($bad),502);
}
foreach (['',str_repeat('ä',20001),"\xFF"] as $text) loadingFails(fn()=>(new Service(fn()=>throw new LogicException('Must not call'),$config))->extract($text,$catalog,[]),0);
loadingFails(fn()=>(new Service(fn()=>throw new LogicException('Must not call'),array_replace($config,['enabled'=>false])))->extract('Text',$catalog,[]),503);
foreach ([['status'=>'incomplete'],$reply(['rows'=>[]]),$reply(array_replace($data,['rows'=>array_fill(0,101,$row)])),$reply(array_replace($data,['extra'=>'bad']))] as $bad) loadingFails(fn()=>(new Service(fn()=>$bad,$config))->extract('Text',$catalog,[]),502);
loadingFails(fn()=>(new Service(fn()=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'refusal']]]]],$config))->extract('Text',$catalog,[]),422);
echo "Loading AI service: seven mail formats, validation, customer matching and errors passed (synthetic responses).\n";
