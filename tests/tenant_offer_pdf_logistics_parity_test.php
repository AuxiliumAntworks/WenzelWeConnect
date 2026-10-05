<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
use App\Views\OfferContentRenderer;
$groupCase=$argv[2]??'children';
$parent=pdfDocumentTestBlock('logistics.services','Logistik','logistics_group',[],['id'=>1,'offer_id'=>10,'sort_order'=>10,'display_number'=>'1']);
$child=pdfDocumentTestBlock('transit.time','Laufzeiten','free_text',[],['id'=>2,'offer_id'=>10,'sort_order'=>20,'display_number'=>'1.1','structure_parent_id'=>1,'structure_area_key'=>'road_transit','content'=>pdfGenerationTestText('Synthetische Laufzeit: zwei Werktage.')]);
$standalone=pdfDocumentTestBlock('custom.text','Weitere Leistungen','free_text',[],['id'=>8,'offer_id'=>10,'sort_order'=>80,'display_number'=>'2','content'=>pdfGenerationTestText('Eigenständiger Inhalt genau einmal.')]);
$blocks=[$parent,$child,$standalone];
switch($groupCase){
 case 'children':
  $second=$child;$second['id']=3;$second['sort_order']=30;$second['display_number']='1.2';$second['title']='Weitere Laufzeiten';$second['content']=pdfGenerationTestText('Zweiter Unterpunkt genau einmal.');array_splice($blocks,2,0,[$second]);break;
 case 'empty_group':$blocks=[$parent,$standalone];break;
 case 'empty_child':$blocks[1]['content']='';break;
 case 'parent_content':$blocks[0]['content']=pdfGenerationTestText('IGNORED GROUP TEXT');$blocks[0]['data_json']=json_encode(['post_content'=>'IGNORED GROUP POST']);break;
 case 'inner_break':$blocks[1]['content']="Vor dem Umbruch.\n{pdf_pagebreak}\nNach dem Umbruch.";break;
 case 'parent_break':$blocks[0]['data_json']=json_encode(['page_break_mode'=>'before_after']);break;
 case 'child_break':$blocks[1]['data_json']=json_encode(['page_break_mode'=>'before_after']);break;
 case 'post_break':$blocks[1]['data_json']=json_encode(['text_align'=>'right','post_content'=>"Nachtext\n{pdf_pagebreak}\nFortsetzung nach dem Umbruch."]);break;
 case 'legacy_ids':$blocks[0]['data_json']=json_encode(['logistics_child_ids'=>[2]]);$blocks[1]['structure_parent_id']=0;break;
 case 'two_groups':
  $parent2=$parent;$parent2['id']=4;$parent2['sort_order']=40;$parent2['display_number']='2';$parent2['title']='Zweite Logistik';
  $child2=$child;$child2['id']=5;$child2['sort_order']=50;$child2['structure_parent_id']=4;$child2['display_number']='2.1';$child2['content']=pdfGenerationTestText('Andere Gruppe genau einmal.');
  $standalone['display_number']='3';$blocks=[$parent,$child,$parent2,$child2,$standalone];break;
 case 'spot':case 'spot_long':
  $spot=[];for($i=1;$i<=($groupCase==='spot_long'?90:3);$i++)$spot[]=['spot_type'=>'ftl','relation_uid'=>'test','quantity'=>'1','loading_unit_label'=>'Planentrailer','price'=>'100','description'=>'Synthetische Position '.sprintf('%03d',$i),'sender_stops'=>[['country'=>'AT','zip'=>'8010','city'=>'Graz']],'recipient_stops'=>[['country'=>'DE','zip'=>'80331','city'=>'München']]];
  $blocks[1]['block_code']='freight.spot';$blocks[1]['structure_area_key']='road_freight';$blocks[1]['config_json']=['editor'=>'freight_spot'];$blocks[1]['data_json']=json_encode(['spot_rows'=>$spot]);break;
 case 'stale_numbers':$blocks[0]['display_number']='9';$blocks[1]['display_number']='4';break;
 case 'table':case 'long':
  $table=[];for($i=1;$i<=($groupCase==='long'?90:3);$i++)$table[]=['Position '.sprintf('%03d',$i),'Synthetischer Tabelleninhalt'];
  $blocks[1]['config_json']=['editor'=>'table'];$blocks[1]['data_json']=json_encode(['table_headers'=>['Leistung','Hinweis'],'table_rows'=>$table]);break;
 default:throw new RuntimeException('Unknown logistics case');
}
// The productive data loader applies this shared numbering/order before rendering too.
$rows=['blocks'=>App\Services\OfferBlockOrderingService::prepareInstances($blocks),'freight'=>[]];
$test=$stand;unset($test['sha256']);$test['destination_countries']=['AT'=>'Österreich','DE'=>'Deutschland'];$test['content']['offer_block_instances']=$blocks;
foreach($test['content']['offer_block_instances'] as &$b)$b['config_json']=json_encode($b['config_json']);unset($b);
if(str_starts_with($groupCase,'spot')){
 foreach($rows['blocks'] as &$b)if($b['id']===2)$b['_destinationCountries']=$test['destination_countries'];unset($b);
}
$legacy=OfferContentRenderer::normalizePageBreakHtml(App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null));
$before=$contactPdo->queryCount;$body=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
contactRoleAssert($contactPdo->queryCount===$before,'Logistics composition queried live data');
if($legacy!==$body&&$output){file_put_contents($output.'/group-'.$groupCase.'-legacy.html',$legacy);file_put_contents($output.'/group-'.$groupCase.'-tenant.html',$body);}
contactRoleAssert($legacy===$body,'Full logistics document differs: '.$groupCase);
contactRoleAssert(substr_count($body,'Eigenständiger Inhalt genau einmal.')===1,'Standalone block missing or duplicated');
contactRoleAssert(!str_contains($body,'IGNORED GROUP'),'Group parent content incorrectly emitted');
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$body);$xpath=new DOMXPath($dom);
contactRoleAssert($xpath->query('//div[@class="logistics-services-section"]//comment()[contains(.,"WENZEL_PDF_PAGEBREAK")]')->length===0,'Page break nested in a held section');
if($output){
 $test['sha256']=hash('sha256',json_encode($test,JSON_THROW_ON_ERROR));
 $reference=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
 $before=$contactPdo->queryCount;$candidate=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-logistics-parity'))->render($test);
 contactRoleAssert($contactPdo->queryCount===$before,'Logistics PDF queried live data');
 foreach(['legacy'=>$reference,'tenant'=>$candidate] as $name=>$bytes)file_put_contents($output.'/group-'.$case.'-'.$groupCase.'-'.$name.'.pdf',$bytes);
}
echo 'PASS logistics '.$groupCase.': full document matches existing sections, titles and page flow; standalone content once, no live reads.'.PHP_EOL;
