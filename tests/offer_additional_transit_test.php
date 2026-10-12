<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferAdditionalTransitService as Transit;
use App\Services\OfferServiceOptionsService as Options;
use App\Services\OfferBlockDataService as Data;
use App\Views\OfferServiceOptionsRenderer as Renderer;
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
foreach ([[7,'Express AT','transit_time','ltl','["AT"]','25',1],[8,'FTL AT','transit_time','ftl','["AT"]','35',1],[9,'Inactive AT','transit_time','ltl','["AT"]','45',0],[12,'Fix Day AT','transit_time','ltl','["AT"]','0',1]] as $row) $insert->execute($row);
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$assert(array_column(Transit::forEditing($block,[]),'source_service_id') === [7,12], 'Country, freight, activity or included-service exclusion failed.');
$assert(array_column(Transit::forOutput($block,[]),'source_service_id') === [7,12], 'PDF needs an unnecessary save before displaying filtered defaults.');
$assert(Transit::forOutput($block,['additional_transit_options'=>null]) === Transit::forEditing($block,[]), 'Null snapshot hides defaults.');
$assert(Transit::fromPost($block,[],[]) === null, 'Old form initialized transit prices.');
$description=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Synthetischer Text für {customer.name}']]]],JSON_THROW_ON_ERROR);
$post=['additional_transit_present'=>'1'];
foreach (Transit::forEditing($block,[]) as $item) foreach (['title','transit_time','description','price_mode','price_value','minimum_value'] as $field) $post['transit_'.$field][$item['source_service_id']]=$item[$field];
$post['transit_title'][7]='Express geändert';$post['transit_description'][7]=$description;$post['transit_price_value'][7]='19,5';$post['transit_price_mode'][7]='percent_freight';$post['transit_minimum_value'][7]='30';
$saved=Transit::fromPost($block,[],$post);
$data=['service_options_source'=>'offer_snapshot','service_options'=>Options::additionalServicesSnapshotForBlock($block),'additional_transit_options'=>$saved];
$serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10')->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
$storedBlock=$block+['data_json'=>$serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn()];
$loaded=Data::effectiveInstanceData($storedBlock);
$assert($loaded['additional_transit_options']===$saved,'Saved data lost during block normalization/readback.');
$output=Options::outputItems($storedBlock,$loaded);
$assert(array_column($output,'title')===['Ladehilfe','Express geändert','Fix Day AT'],'Additional services or alternative order changed.');
$assert($output[1]['description']===$description && $output[1]['price_value']==='19.50' && $output[1]['minimum_value']==='30.00','Edited description or prices lost.');
$assert(Transit::fromPost($block,$loaded,[])===$saved,'Older form deleted saved alternatives.');
$serviceOptionsPdo->exec("UPDATE offer_service_options SET title='Central change',price_value='999' WHERE id=7");
$assert(Transit::forOutput($block,$loaded)[0]['price_value']==='19.50','Catalog changed captured price.');
logisticsTestData(11,['selected_service_id'=>7]);
$assert(array_column(Transit::forOutput($block,$loaded),'source_service_id')===[12,1],'Changing included service duplicated it or lost former standard.');
logisticsTestData(11,['selected_service_id'=>999]);
$assert(array_column(Transit::forOutput($block,$loaded),'source_service_id')===[12,1],'Invalid selection differs from standard fallback.');
logisticsTestData(11,['selected_service_id'=>1]);
logisticsTestData(101,['destinations'=>['delivery'=>['country'=>'DE']]]);
$assert(Transit::forOutput($block,$loaded)===[],'Stored alternatives bypass country filter.');
logisticsTestData(101,['destinations'=>['delivery'=>['country'=>'AT']]]);
logisticsTestData(102,['freight_type'=>'ftl']);
$assert(Transit::forOutput($block,$loaded)===[],'Stored alternatives bypass freight filter.');
logisticsTestData(102,['freight_type'=>'ltl']);
foreach ([2,3,8,9,999] as $id) {
 $bad=$post; $bad['transit_title'][$id]='Invalid';
 try { Transit::fromPost($block,$loaded,$bad); throw new LogicException('Invalid source accepted '.$id); } catch (RuntimeException $expected) {}
}
$assert(Transit::forEditing(['block_code'=>'surcharge.transit_time'],[])===[],'Separate standard editor changed.');
$assert(Transit::fromPost(['block_code'=>'surcharge.transit_time'],[],$post)===null,'Other block accepted transit fields.');
$pdf=Renderer::pdfHtml($block,$output,['AT'=>'Österreich']);
$assert(str_contains($pdf,'service-options-compact') && str_contains($pdf,'Express geändert') && str_contains($pdf,'19,50 % der Frachtkosten, mind. € 30,00') && !str_contains($pdf,'Standard AT'),'PDF omitted edited alternatives or duplicated standard.');
$html=Renderer::optionsFormHtml(Options::formData($data['service_options'],'service',$storedBlock,$loaded));
$assert(substr_count($html,'name="additional_transit_present"')===1 && str_contains($html,'data-editorjs="on"') && str_contains($html,'data-editor-variables=') && str_contains($html,'wc-form-grid'),'Editor/variable/accordion integration missing.');
$assert(!str_contains($html,'name="transit_title[1]"') && str_contains($html,'name="transit_title[7]"'),'Editor includes standard or omits alternative.');
$assert(substr_count($pdf,'<table ')===2 && str_contains($pdf,'Weitere Laufzeiten'), 'PDF sections are not separated.');
$assert(str_contains(Renderer::plain($block,$output,['AT'=>'Österreich']),'Weitere Laufzeiten'),'Native PDF separation missing.');
$blankMarker=$post;$blankMarker['additional_transit_present']='';
$assert(Transit::fromPost($block,$loaded,$blankMarker)===$saved,'Blank presence marker dropped valid form fields.');
$removed=Transit::fromPost($block,$loaded,['additional_transit_present'=>'1','transit_removed_ids'=>['7']]);
$assert(array_column(Transit::forOutput($block,['additional_transit_options'=>$removed]),'source_service_id')===[12],'Removed alternative remains visible.');
$serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10')->execute([json_encode(['additional_transit_options'=>$removed],JSON_THROW_ON_ERROR)]);
$roundTrip=Data::effectiveInstanceData($block+['data_json'=>$serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn()]);
$assert(array_column(Transit::forEditing($block,$roundTrip),'source_service_id')===[12],'Removed alternative returned after saving/reopening.');
$removedAll=Transit::fromPost($block,$roundTrip,['additional_transit_present'=>'1','transit_removed_ids'=>['12']]);
$assert(Transit::forOutput($block,['additional_transit_options'=>$removedAll])===[],'Last removed alternative returned in PDF.');
foreach ([1,3,8,999,'bad'] as $id) {
 try { Transit::fromPost($block,$loaded,['transit_removed_ids'=>[$id]]);throw new LogicException('Invalid removal accepted'); } catch (RuntimeException $expected) {}
}
$assert(str_contains($html,'data-service-allow-empty="1"') && str_contains($html,'data-service-source-id="7"'),'Last alternative cannot be removed.');
$assert(Transit::forEditing($block,['additional_transit_options'=>[]])===[],'Explicit empty snapshot refilled itself.');
$serviceOptionsPdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=11');
$assert(count(Transit::forEditing($block,[]))===3,'Offer without a standard transit block lost the first alternative.');
$removedWithoutStandard=Transit::fromPost($block,[],['additional_transit_present'=>'1','transit_removed_ids'=>[1,7,12]]);
$assert($removedWithoutStandard===[] && Transit::forOutput($block,['additional_transit_options'=>$removedWithoutStandard])===[],'Empty removal snapshot refills from catalog.');
$serviceOptionsPdo->exec('UPDATE offer_block_instances SET is_enabled=1 WHERE id=11');
$bad=$post;$bad['transit_price_value'][7]='invalid';
try { Transit::fromPost($block,$loaded,$bad); throw new LogicException('Invalid price accepted'); } catch (RuntimeException $expected) {}
$bad=$post;$bad['transit_description'][7]=['invalid'];
try { Transit::fromPost($block,$loaded,$bad); throw new LogicException('Array description accepted'); } catch (RuntimeException $expected) {}
echo "Additional transit: filtering, snapshot, old forms, edits, SQLite save/readback, standard changes, invalid sources, PDF and editor passed.\n";
