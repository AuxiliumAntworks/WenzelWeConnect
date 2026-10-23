<?php
declare(strict_types=1);
require __DIR__.'/offer_additional_service_filter_test.php';
use App\Services\{OfferAdditionalServiceFilter as TypeFilter,OfferServiceOptionsService as TypeOptions};
use App\Views\OfferServiceOptionsRenderer as TypeRenderer;
// Exercise the actual save service and actual rendered row fields, not a duplicate serializer.
$siblingBeforeType=$read(12);
$renderPost=static function(array $items):array {
 $html='';foreach($items as $i=>$item)$html.=TypeRenderer::rowHtml($item,$i,'service',true);
 $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);$pairs=[];
 foreach($xp->query('//input[@name]|//select[@name]|//textarea[@name]') as $field){
  $value=$field->tagName==='textarea'?$field->textContent:$field->getAttribute('value');
  if($field->tagName==='select')$value=$xp->query('option[@selected]',$field)->item(0)?->getAttribute('value')??'';
  $pairs[]=urlencode($field->getAttribute('name')).'='.urlencode($value);
 }
 parse_str(implode('&',$pairs),$post);return $post;
};
$insert->execute([30,'Zuschlag AT','surcharge','piece_goods','["AT"]','18.50',1]);
$insert->execute([31,'Zuschlag DE','surcharge','piece_goods','["DE"]','30',1]);
$p->exec("UPDATE offer_service_options SET category_codes_json='[\"piece_goods\"]',piece_goods_scope='parcel' WHERE id IN(30,31)");
// Fresh live block: posted type applies immediately on takeover, together with parcel/country.
logisticsTestData(10,[]);
$data=$save([TypeFilter::KEY=>'parcel',TypeFilter::TYPE_KEY=>'surcharge','takeover_additional_services'=>'1']);
filterCheck(array_column($data['service_options'],'title')===['Zuschlag AT'],'Takeover ignored newly posted category or country');
filterCheck($data[TypeFilter::TYPE_KEY]==='surcharge','Type selection not persisted');
$model=TypeOptions::formData($data['service_options'],'service',$read(),$data);
filterCheck(array_column($model['catalogItems'],'title')===['Zuschlag AT'],'Catalog dropdown ignores type');
$html=TypeRenderer::optionsFormHtml($model);$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
filterCheck($xp->query('//select[@name="additional_services_type_filter" and not(@disabled)]/option[@selected and @value="surcharge"]')->length===1,'Enabled selection missing');
filterCheck($xp->query('//template//input[contains(@name,"service_service_type") and @value="surcharge"]')->length===1,'New manual row loses current type');
// Missing metadata is deliberately not inferred from titles or current catalog.
$data['service_options'][]=TypeOptions::normalizeItem(['title'=>'Historischer Zuschlag','price_value'=>'42.17','category_codes'=>['piece_goods']]);
$data[TypeFilter::TYPE_KEY]='';logisticsTestData(10,$data);
$all=$data['service_options'];$post=$renderPost($all);$post['service_price_value'][0]='19,99';
$data=$save($post+[TypeFilter::TYPE_KEY=>'surcharge']);
filterCheck(count($data['service_options'])===2,'Switch to surcharge deleted or duplicated copies');
$visible=TypeOptions::formData($data['service_options'],'service',$read(),$data)['items'];
filterCheck(array_column($visible,'title')===['Zuschlag AT']&&$visible[0]['price_value']==='19.99','Filtered editor incorrect');
$p->exec("UPDATE offer_service_options SET title='Neuer Katalogpreis',price_value='999',service_type='additional_service' WHERE id=30");
$post=$renderPost($visible);$post['service_price_value'][0]='21,23';
$data=$save($post+[TypeFilter::TYPE_KEY=>'additional_service']);
filterCheck(count($data['service_options'])===2,'Switch away erased hidden copy');
$visible=TypeOptions::formData($data['service_options'],'service',$read(),$data)['items'];
filterCheck(array_column($visible,'title')===['Historischer Zuschlag'],'Historical copy reclassified');
$visible[0]['price_value']='43.21';
$data=$save($renderPost($visible)+[TypeFilter::TYPE_KEY=>'']);
filterCheck(array_column($data['service_options'],'price_value')===['21.23','43.21'],'Roundtrip lost individual prices');
filterCheck(array_column(TypeOptions::outputItems($read(),$data),'title')===['Zuschlag AT','Historischer Zuschlag'],'Return to both failed');
foreach(['surcharge'=>['Zuschlag AT'], 'additional_service'=>['Historischer Zuschlag']] as $type=>$titles){
 $filtered=array_replace($data,[TypeFilter::TYPE_KEY=>$type]);
 $output=TypeOptions::outputItems($read(),$filtered);
 filterCheck(array_column($output,'title')===$titles,'PDF output ignores category');
 $html=TypeRenderer::pdfHtml($read(),$output,['AT'=>'Österreich']);
 filterCheck(str_contains($html,'<h4>Zuschläge</h4>')===($type==='surcharge'),'Wrong PDF table');
}
$data=$save([TypeFilter::TYPE_KEY=>'surcharge']);
filterCheck($save([])[TypeFilter::TYPE_KEY]==='surcharge','Older form erased saved filter');
$stored=$read();foreach([['surcharge'],'transit_time','invalid',null,1] as $invalid){
 try{$save([TypeFilter::TYPE_KEY=>$invalid]);throw new LogicException('Invalid type accepted');}
 catch(DomainException){filterCheck($read()===$stored,'Invalid type wrote data');}
}
filterCheck(TypeFilter::typeValue($read(12))==='' && $read(12)===$siblingBeforeType,'Sibling block changed');
$transit=$read(11);filterCheck(TypeFilter::typeFromPost($transit,[TypeFilter::TYPE_KEY=>'surcharge'])==='','Transit block adopted additional filter');
// Additional transit stays independent, and the filter needs no database lookup.
$rows=[['title'=>'Transit','service_type'=>'transit_time'],['title'=>'Old'],['title'=>'Charge','service_type'=>'surcharge']];
$context=TypeFilter::withData($read(),[TypeFilter::TYPE_KEY=>'surcharge']);
filterCheck(array_column(TypeFilter::filterTypes($rows,$context),'title')===['Transit','Charge'],'Additional-transit selection changed');
// Empty-result row must also retain selected surcharge when manually completed.
$empty=$data;$empty['service_options']=[];$empty['service_options_source']='offer_snapshot';
$model=TypeOptions::formData([],'service',$read(),$empty);
filterCheck($model['items'][0]['service_type']==='surcharge','Empty-result row loses surcharge type');
echo "Type filter: actual save/takeover/reload, catalog and PDF, all/category roundtrip, historical metadata, individual prices, old forms, invalid input, manual empty/template rows and sibling isolation passed.\n";
