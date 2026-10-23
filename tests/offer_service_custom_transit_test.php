<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferServiceParameterTexts as Texts;
use App\Services\OfferServiceCustomParameter as Custom;
use App\Services\OfferAdditionalTransitService as Transit;
$eur='custom_eur_'.str_repeat('a',24);$percent='custom_percent_'.str_repeat('b',24);
$values=Texts::defaults()+[$eur=>Custom::definition($eur,['label'=>'Je Palette','unit'=>'je Palette']),$percent=>Custom::definition($percent,['label'=>'Versicherung','unit'=>'vom Warenwert'])];
$serviceOptionsPdo->exec('CREATE TABLE offer_settings (setting_key TEXT,setting_value TEXT,is_active INT)');
$serviceOptionsPdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)')->execute([Texts::KEY,json_encode($values)]);
$serviceOptionsPdo->exec("UPDATE offer_service_options SET service_type='transit_time',category_code='ltl',category_codes_json='[\"ltl\"]',countries_json='[\"AT\"]' WHERE id=2");
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
foreach ([$eur,$percent] as $mode) {
 $data=['service_options_source'=>'offer_snapshot','service_options'=>[], 'additional_transit_items'=>Transit::forEditing($block,[])];
 $post=['additional_transit_present'=>'1','transit_title'=>[2=>'Eigene Laufzeit'],'transit_transit_time'=>[2=>'48h'],'transit_description'=>[2=>'Test'],'transit_price_mode'=>[2=>$mode],'transit_price_value'=>[2=>'8.50'],'transit_minimum_value'=>[2=>'25']];
 $items=Transit::fromPost($block,$data,$post);
 $found=array_values(array_filter($items,static fn($item)=>$item['source_service_id']===2));
 if (!$found || $found[0]['price_mode']!==$mode || !isset($found[0]['price_texts'][$mode])) throw new RuntimeException('Additional transit loses selected custom parameter');
}
echo "additional transit custom selection/save snapshot passed\n";
