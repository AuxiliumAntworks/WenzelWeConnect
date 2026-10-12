<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$original=Options::additionalServicesSnapshotForBlock($block);
$original[0]['title']='Individuell vereinbarte Ladehilfe';$original[0]['price_value']='7.00';
$data=['service_options_source'=>'offer_snapshot','service_options'=>$original];
$before=Options::formData($original,'service',$block,$data);
$insert->execute([20,'Später neu <Zusatzleistung>','additional_service','ltl','["AT"]','12.50',1]);
$insert->execute([21,'Alle Länder','additional_service','ltl','[]','0',1]);
$serviceOptionsPdo->exec("UPDATE offer_service_options SET category_codes_json=json_array(category_code),price_note='nach Vereinbarung',linked_service_option_id=3,minimum_value='25',price_mode='percent_freight',scale_json='[{\"label\":\"Stufe A\",\"runtime\":\"24h\",\"price\":\"12,50 %\",\"note\":\"Test\"}]' WHERE id=20");
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$model=Options::formData($original,'service',$block,$data);
$assert($model['items']===$original,'Reading the catalog replaced individual offer data.');
$assert(count($before['catalogItems'])===1 && count($model['catalogItems'])===3,'New services are missing, or incompatible/inactive/transit services escaped the filters.');
$assert(array_column($model['catalogItems'],'title')===['Alle Länder','Ladehilfe','Später neu <Zusatzleistung>'],'Unexpected catalog candidates.');
$assert(!isset(Options::formData([], 'service', $block, [])['catalogItems']),'Initial central workflow changed.');
$assert(!isset(Options::formData([], 'default_service')['catalogItems']),'Catalog exposed in unrelated editor.');
$html=Renderer::optionsFormHtml($model);
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
$payload=json_decode($xp->query('//script[@data-service-catalog-items]')->item(0)->textContent,true,512,JSON_THROW_ON_ERROR);
$assert($payload===$model['catalogItems'],'Catalog payload lost data.');
$assert(!str_contains($xp->query('//script[@data-service-catalog-items]')->item(0)->textContent,'<Zusatzleistung>'),'Catalog JSON is not HTML-safe.');
$assert($xp->query('//select[@data-service-catalog-select and not(@name)]/option')->length===4,'Choice field submits an unintended catalog reference.');
// Serialize real rendered rows through the existing POST normalizer, then persist/read.
$expected=[$original[0],$payload[2]];$pairs=[];
foreach($expected as $i=>$item){
 $row=new DOMDocument();@$row->loadHTML('<?xml encoding="UTF-8">'.Renderer::rowHtml($item,$i,'service',true));$rx=new DOMXPath($row);
 foreach($rx->query('//input[@name]|//select[@name]|//textarea[@name]') as $field){
  $value=$field->tagName==='textarea'?$field->textContent:$field->getAttribute('value');
  if($field->tagName==='select')$value=$rx->query('option[@selected]',$field)->item(0)?->getAttribute('value')??'';
  $pairs[]=urlencode($field->getAttribute('name')).'='.urlencode($value);
 }
}
parse_str(implode('&',$pairs),$post);$saved=Options::optionsFromPost($post);
$assert($saved===$expected,'Copy lost existing conditions, references, notes, minimum, scale or country/category.');
$data['service_options']=$saved;
$serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10')->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
$loaded=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
$serviceOptionsPdo->exec("UPDATE offer_service_options SET title='Später geändert',price_value='999' WHERE id=20");
$assert(Options::formData($loaded['service_options'],'service',$block,$loaded)['items']===$expected,'Reload changed copied offer conditions.');
$pdf=Renderer::pdfHtml($block,Options::outputItems($block,$loaded),['AT'=>'Österreich']);
$assert(str_contains($pdf,'Individuell vereinbarte Ladehilfe')&&str_contains($pdf,'Später neu &lt;Zusatzleistung&gt;')&&!str_contains($pdf,'Später geändert'),'PDF did not use both saved copies.');
$serviceOptionsPdo->exec('UPDATE offer_service_options SET is_active=0');
$empty=Options::formData($loaded['service_options'],'service',$block,$loaded);
$assert($empty['catalogItems']===[] && $empty['items']===$expected,'Empty catalog removed offer data.');
echo "Catalog takeover: late entries, country/freight/type/active filters, safe payload, exact row roundtrip, SQLite persistence, snapshots and PDF passed.\n";
