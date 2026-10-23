<?php
declare(strict_types=1);
require __DIR__.'/offer_service_type_filter_test.php';
use App\Services\{OfferServiceSections as Sections,OfferServiceOptionsService as Options,OfferAdditionalTransitService as Transit,OfferBlockDataService as Data,OfferBlockEditSaveService};
use App\Views\OfferServiceOptionsRenderer as Renderer;
$legacyBefore=$read(12);
$marker=[Sections::KEY=>1];
// Simulate migration 463's new rule at the existing relative position.
App\Services\OfferStructureService::rules(true);
$p->exec("INSERT INTO offer_structure_rules(area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) SELECT 'road_surcharge','Zuschläge','logistics_container',sort_order+1,1,0,1,NOW(),NOW() FROM offer_structure_rules WHERE area_key='road_additional'");
App\Services\OfferStructureService::rules(true);

logisticsTestData(102,['freight_type'=>'ltl']);
$p->exec("UPDATE offer_service_options SET category_code='ltl',category_codes_json='[\"ltl\"]'");
$insert->execute([32,'Zuschlag AT neu','surcharge','ltl','["AT"]','15',1]);
$insert->execute([7,'Express AT','transit_time','ltl','["AT"]','25',1]);
$insert->execute([8,'Termin AT','transit_time','ltl','["AT"]','12',1]);
$p->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
logisticsTestData(11,$marker+['selected_service_id'=>1]);
logisticsTestData(10,$marker);
logisticsTestBlock(13,Sections::SURCHARGE_CODE,$marker,100,1,7);
$saveBlock=static function(int $id,array $post)use($p,$read):array {
 $_POST=$post+['save_action'=>'save','edit_status'=>'open'];$_GET=[];
 try{(new OfferBlockEditSaveService())->handle($p,1,$id,$read($id),0);}catch(FilterSaveRedirect){}
 return json_decode($read($id)['data_json'],true,512,JSON_THROW_ON_ERROR);
};
filterCheck(array_column(Transit::forEditing($read(11),$marker+['selected_service_id'=>1]),'source_service_id')===[7,8],'New transit alternatives/exclusion');
filterCheck(Transit::forEditing($read(10),$marker)===[]&&Transit::forEditing($read(13),$marker)===[],'Alternatives leaked to additional/surcharge');
foreach([10=>'additional_service',13=>'surcharge'] as $id=>$type){
 $data=$saveBlock($id,['takeover_additional_services'=>'1','additional_services_type_filter'=>'']);
 filterCheck($data[Sections::KEY]===1,'Takeover dropped cohort');
 filterCheck(array_unique(array_column($data['service_options'],'service_type'))===[$type],'Wrong takeover category');
 filterCheck(!isset(Options::formData($data['service_options'],'service',$read($id),$data)['additionalTransitItems']),'Wrong editor owns alternatives');
}
$post=['additional_transit_present'=>'1','selected_service_id'=>1];
foreach(Transit::forEditing($read(11),$marker+['selected_service_id'=>1]) as $item)foreach(['title','transit_time','description','price_mode','price_value','minimum_value'] as $field)$post['transit_'.$field][$item['source_service_id']]=$item[$field];
$post['transit_price_value'][7]='19,73';
$data=$saveBlock(11,$post);
filterCheck($data[Sections::KEY]===1,'Save dropped immutable block marker');
$loaded=Data::effectiveInstanceData($read(11));
$out=Options::outputItems($read(11),$loaded);
filterCheck(array_column($out,'title')===['Standard AT','Express AT','Termin AT'],'Standard or alternative output wrong');
filterCheck($out[1]['price_value']==='19.73','Individual price not saved/reloaded');
$p->exec("UPDATE offer_service_options SET price_value='999' WHERE id=7");
filterCheck(Options::outputItems($read(11),Data::effectiveInstanceData($read(11)))[1]['price_value']==='19.73','Central price replaced copy');
$html=Renderer::optionsFormHtml(Options::formData([],'service',$read(11),$loaded));
filterCheck(str_contains($html,'name="transit_price_value[7]"')&&str_contains($html,'name="selected_service_id"'),'Transit form missing actual price/selection');
$pdf=Renderer::pdfHtml($read(11),$out,['AT'=>'Österreich']);
filterCheck(str_contains($pdf,'Weitere Laufzeiten')&&str_contains($pdf,'19,73'),'Transit PDF omitted price/table');
filterCheck(!str_contains($pdf,'<h4>Zuschläge</h4>'),'Wrong heading in transit PDF');
$data=$saveBlock(11,['selected_service_id'=>7]);
$out=Options::outputItems($read(11),Data::effectiveInstanceData($read(11)));
filterCheck($out[0]['id']===7&&!in_array(7,array_column(array_slice($out,1),'source_service_id'),true),'Changed standard duplicated');
$data=$saveBlock(11,['selected_service_id'=>1]);
filterCheck(Options::outputItems($read(11),Data::effectiveInstanceData($read(11)))[1]['price_value']==='19.73','Selection roundtrip lost price');
$saveBlock(11,['transit_removed_ids'=>[7],'additional_transit_present'=>1]);
filterCheck(array_column(Transit::forEditing($read(11),Data::effectiveInstanceData($read(11))),'source_service_id')===[8],'Removal not retained');
filterCheck($read(12)['data_json']===$legacyBefore['data_json'],'Legacy sibling changed');
filterCheck(Sections::ownsOptionalTransit($read(12)),'Legacy additional lost transit');
filterCheck(!Sections::ownsOptionalTransit(['block_code'=>'surcharge.transit_time']),'Legacy transit changed');
filterCheck(Sections::catalogForOffer([['code'=>Sections::SURCHARGE_CODE],['code'=>'surcharge.additional_services']],false)===[['code'=>Sections::SURCHARGE_CODE],['code'=>'surcharge.additional_services']],'Old offer cannot select the new library block');
$blocks=$p->query('SELECT * FROM offer_block_instances WHERE id IN(100,11,10,13)')->fetchAll();
$children=App\Services\OfferLogisticsContextService::pdfChildren($blocks,$read(100));
filterCheck(array_column($children,'id')===[11,10,13],'Surcharge must follow additional within logistics group');
echo "Sections: real save/reload/takeover, separate category and transit ownership, individual price roundtrip, standard switch, removal, legacy/sibling preservation and logistics order passed.\n";
