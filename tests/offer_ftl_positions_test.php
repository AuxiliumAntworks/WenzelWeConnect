<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\OfferFreightSpotService as Spot;
use App\Views\OfferFreightSpotRenderer as Renderer;
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$relation = [
    'sender_stops'=>[['country'=>'AT','zip'=>'8401','name'=>'Absender']],
    'recipient_stops'=>[['country'=>'DE','zip'=>'80331','name'=>'Empfänger']],
    'adr'=>'1','description'=>'Gemeinsamer Hinweis',
    'positions'=>[
        ['quantity'=>'1','trailer'=>'Planentrailer','loading_type'=>'rear','price'=>'150'],
        ['quantity'=>'2','trailer'=>'Megatrailer','loading_type'=>'other','loading_type_other'=>'Mitnahmestapler','price'=>'275', 'sender_stops'=>[['country'=>'CH','zip'=>'9999']], 'adr'=>'0'],
    ],
];
$post=['spot_ftl_relations'=>[$relation, array_replace($relation, ['positions'=>[$relation['positions'][0]]])]];
$rows=Spot::rowsFromPost($post, []);
$assert(count($rows)===3, 'All positions must be saved.');
$assert($rows[0]['relation_uid']===$rows[1]['relation_uid'] && $rows[0]['relation_uid']!==$rows[2]['relation_uid'], 'Positions lost their parent relation.');
$assert($rows[1]['sender_zip']==='8401' && $rows[1]['adr']==='1', 'Position input must not override relation addresses or options.');
$assert($rows[1]['loading_type_other']==='Mitnahmestapler' && $rows[1]['loading_unit_label']==='Megatrailer', 'Freight fields lost.');
$stored=Spot::normalizeRows(json_decode(json_encode($rows),true));
$groups=Spot::ftlGroups($stored);
$assert(count($groups)===2 && count($groups[0]['positions'])===2 && count($groups[1]['positions'])===1, 'Reload must retain relation/position structure.');
$roundTrip=Spot::normalizeRows(Spot::rowsFromPost(['spot_ftl_relations'=>$groups], []));
foreach ($stored as $i=>$row) foreach (['relation_uid','sender_stops','recipient_stops','quantity','loading_unit_label','loading_type','loading_type_other','price','adr'] as $field) {
    $assert($row[$field]===$roundTrip[$i][$field], 'Reload/save changed '.$field);
}
$html=Renderer::html(['spot_rows'=>array_slice($stored,0,2), 'spot_show_unit_prices_pdf'=>true]);
$assert(substr_count($html,'Abgang / Abholung')===1 && substr_count($html,'>Anzahl</th>')===1, 'Positions need one route and one table header.');
foreach (['Planentrailer','Megatrailer','Mitnahmestapler','700,00 EUR'] as $text) $assert(str_contains($html,$text), 'PDF detail missing: '.$text);
$legacy=Spot::rowsFromPost(['spot_ftl_relations'=>[['sender_zip'=>'8401','recipient_zip'=>'80331','quantity'=>'3','trailer'=>'Altbestand','price'=>'90']]],[]);
$assert(count(Spot::ftlGroups($legacy)[0]['positions'])===1 && $legacy[0]['quantity']==='3', 'Old flat forms must remain supported.');
$assert(count(Spot::ftlGroups([['spot_type'=>'ftl','quantity'=>'1'],['spot_type'=>'ftl','quantity'=>'2']]))===2, 'Legacy rows without UID must not be silently merged.');
echo "offer FTL positions test passed\n";
