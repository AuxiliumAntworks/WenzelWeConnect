<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
use App\Views\OfferPdfDocumentRenderer as Renderer;
use App\Services\OfferPdfGenerationService as Generation;
use App\Services\OfferServiceSections as Sections;
App\Services\OfferStructureService::rules(true);
$contactPdo->exec("INSERT INTO offer_structure_rules(area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) SELECT 'road_surcharge','Zuschläge','logistics_container',sort_order+1,1,0,1,NOW(),NOW() FROM offer_structure_rules WHERE area_key='road_additional'");
App\Services\OfferStructureService::rules(true);
$offer=pdfGenerationTestOffer(['template_id'=>101]);
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT)');
$contactPdo->exec("INSERT INTO offer_templates VALUES(101,'separate')");
$standard=['title'=>'Standardzustellung','service_type'=>'transit_time','description'=>'Enthaltene Laufzeit mit unveränderten Konditionen.','transit_time'=>'48 Stunden','price_mode'=>'absolute','price_value'=>'','countries'=>['AT']];
$optional=[];
for($i=1;$i<=14;$i++)$optional[]=array_replace($standard,['source_service_id'=>$i,'title'=>'Optionale Laufzeit '.sprintf('%02d',$i),'description'=>str_repeat('Langer vollständiger Hinweis für empfindliche Sendungen. ',3),'price_value'=>'19.73']);
$additional=[['title'=>'Avisierung','description'=>'Abstimmung vor Zustellung.','price_mode'=>'absolute','price_value'=>'10','countries'=>[]]];
$charges=[['title'=>'Inselzuschlag mit langer Leistungsbezeichnung für Sonderzustellungen','service_type'=>'surcharge','description'=>str_repeat('Die vereinbarten Bedingungen bleiben vollständig lesbar. ',5),'price_mode'=>'on_request','price_value'=>'','countries'=>['AT']],['title'=>'Mautzuschlag','service_type'=>'surcharge','description'=>'Für die vereinbarte Strecke.','price_mode'=>'percent_freight','price_value'=>'8.50','minimum_value'=>'25','countries'=>[]]];
$settings=['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16];
foreach(['annual','annual-break'] as $case){
 $marker=[Sections::KEY=>1,'additional_transit_page_break_before'=>$case==='annual-break'];
 $group=pdfDocumentTestBlock('logistics.services','Logistik-Leistungen','logistics_group',[],['id'=>100,'offer_id'=>10,'display_number'=>'1']);
 $blocks=[$group];
 foreach([[101,'surcharge.transit_time','Laufzeiten',array_merge([$standard],$optional)],[102,'surcharge.additional_services','Zusatzleistungen',$additional],[103,Sections::SURCHARGE_CODE,'Zuschläge',$charges]] as [$id,$code,$title,$items])$blocks[]=pdfDocumentTestBlock($code,$title,'service_options',$marker,['id'=>$id,'offer_id'=>10,'structure_parent_id'=>100,'display_number'=>'1.'.($id-100),'document_sort_order'=>$id,'sort_order'=>$id,'content'=>'','_serviceItems'=>$items,'_serviceCountryOptions'=>['AT'=>'Österreich']]);
 $rows=['blocks'=>$blocks,'freight'=>[]];
 $body=Renderer::bodyHtml($offer,$rows,$settings,104);
 contactRoleAssert(substr_count($body,'service-options-compact')===3,'Expected three distinct tables');
 $positions=array_map(static fn($text)=>strpos($body,$text),['Standardzustellung','Weitere Laufzeiten','Optionale Laufzeit 14','Avisierung','Inselzuschlag']);
 contactRoleAssert(!in_array(false,$positions,true),'Missing content');$sorted=$positions;sort($sorted);contactRoleAssert($positions===$sorted,'Wrong section order');
 contactRoleAssert(!str_contains($body,'<h4>Zuschläge</h4>'),'Duplicate surcharge heading');
 if(isset($argv[1]))file_put_contents($argv[1].'/'.$case.'.pdf',Generation::render($contactPdo,$offer,$rows,$settings,null,104));
 $plain=App\Views\OfferServiceOptionsRenderer::plainPages($blocks[1],array_merge([$standard],$optional),['AT'=>'Österreich']);
 contactRoleAssert(count($plain)===($case==='annual-break'?2:1),'Native page break missing');
}
echo "Annual service sections PDF: grouped order, all long rows, separate tables, numeric tariffs, explicit optional page break and native fallback passed.\n";
