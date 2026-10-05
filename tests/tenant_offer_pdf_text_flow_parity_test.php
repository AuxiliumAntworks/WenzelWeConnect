<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';

// Each case compares the real legacy document composer with a captured Wenzel stand.
$flowCase=$argv[2]??'left';
contactRoleAssert(in_array($flowCase,['left','center','right','justify','plain','blank','zero','breaks','long','multiple_intro','long_intro'],true),'Unknown text-flow fixture');
$align=in_array($flowCase,['left','center','right','justify'],true)?$flowCase:'left';
$main=pdfGenerationTestText('Dieser Haupttext prüft die unveränderte Ausrichtung und den Zeilenumbruch bei längeren Absätzen. Alle Angaben sind ausschließlich synthetisch.');
$post=pdfGenerationTestText('Dieser Nachtext muss mit dem bisherigen Abstand unter dem Haupttext stehen.');
$intro=pdfGenerationTestText('Guten Tag, dieses Angebot dient ausschließlich dem lokalen PDF-Vergleich.');
if($flowCase==='plain'){$main=" \nEin einfacher Haupttext.\nZweite Zeile.\n ";$post=" \nEin einfacher Nachtext.\n ";$intro=" \nGuten Tag,\nsynthetische Einleitung.\n ";}
if($flowCase==='zero'){$main='0';$post='0';}
if($flowCase==='blank'){$main=" \n ";$post=" \n ";}
if($flowCase==='breaks'){$main=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Text vor dem Umbruch.']],['type'=>'paragraph','data'=>['text'=>'{pagebreak}']],['type'=>'paragraph','data'=>['text'=>'Text nach dem Umbruch.']]]]);}
$long=static function(string $label):string{$blocks=[];for($i=1;$i<=70;$i++)$blocks[]=['type'=>'paragraph','data'=>['text'=>$label.' '.sprintf('%02d',$i).': Dieser längere Absatz prüft den unveränderten automatischen Seitenwechsel und die vollständige Ausgabe aller synthetischen Angebotsinformationen.']];return json_encode(['blocks'=>$blocks],JSON_UNESCAPED_UNICODE);};
if($flowCase==='long')$main=$long('Haupttext');
if($flowCase==='long_intro')$intro=$long('Einleitung');
$rows=['blocks'=>[
 pdfDocumentTestBlock('intro.signature','Einleitung','free_text',['text_align'=>$align,'page_break_mode'=>in_array($flowCase,['long_intro','multiple_intro'],true)?'before':'none'],['id'=>1,'offer_id'=>10,'content'=>$intro]),
 pdfDocumentTestBlock('custom.text','Leistungen','free_text',['text_align'=>$align,'post_content'=>$post],['id'=>2,'offer_id'=>10,'display_number'=>'1','content'=>$main]),
],'freight'=>[]];
if($flowCase==='multiple_intro')array_splice($rows['blocks'],1,0,[pdfDocumentTestBlock('intro.signature','Zweite Einleitung','free_text',['text_align'=>'right'],['id'=>3,'offer_id'=>10,'content'=>pdfGenerationTestText('Zweite Einleitung bleibt vor den Leistungen und erscheint genau einmal.')])]);
$test=$stand;unset($test['sha256']);$test['content']['offer_block_instances']=$rows['blocks'];
foreach($test['content']['offer_block_instances'] as &$block){$block['config_json']=json_encode($block['config_json']);$block['sort_order']=$block['id'];}unset($block);
$legacy=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null);
$before=$contactPdo->queryCount;$actual=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
contactRoleAssert($contactPdo->queryCount===$before,'Text-flow composition read live data');
// Both paths share exactly the same source values; no normalization of visible layout is allowed.
$legacy=App\Views\OfferContentRenderer::normalizePageBreakHtml($legacy);
$legacy=preg_replace('~(?:\s*<!--WENZEL_PDF_PAGEBREAK-->\s*)+$~','',$legacy)??$legacy;
if($output){file_put_contents($output.'/text-flow-'.$flowCase.'-legacy.html',$legacy);file_put_contents($output.'/text-flow-'.$flowCase.'-tenant.html',$actual);}
contactRoleAssert($legacy===$actual,'Full document HTML differs: '.$flowCase);
// Matrix free text uses its own existing wrapper classes and spacing, with prices untouched.
$freight=$test;$freight['content']['offer_block_instances'][1]['block_code']='freight.matrix';
$freight['content']['offer_block_instances'][1]['title']='Frachtkosten';
$freight['content']['offer_block_instances'][1]['structure_parent_id']=4;
$freight['content']['offer_block_instances'][1]['sort_order']=3;
$freight['content']['offer_block_instances'][]=['id'=>4,'offer_id'=>10,'block_code'=>'logistics.services','title'=>'Logistik','sort_order'=>2];
$freight['content']['offer_freight_matrices']=[['id'=>5,'offer_id'=>10,'block_instance_id'=>2,'name'=>'Österreich','price_basis'=>'PAL','load_unit_code'=>'EUP','currency'=>'EUR']];
$freight['content']['offer_freight_matrix_rows']=[['id'=>6,'offer_matrix_id'=>5,'row_label'=>'1 EUP','sort_order'=>1]];
$freight['content']['offer_freight_matrix_cells']=[['offer_matrix_id'=>5,'offer_matrix_row_id'=>6,'zone_no'=>1,'zone_label'=>'Nord','price'=>'123.45','currency'=>'EUR']];
if($flowCase==='right'){
 $before=$contactPdo->queryCount;$freightHtml=(new App\Tenancy\TenantOfferPdfDocument())->compose($freight)['body_html'];
 contactRoleAssert($contactPdo->queryCount===$before,'Freight text read live data');
 foreach(['before'=>$main,'after'=>$post] as $side=>$content){
  $expected=App\Views\OfferContentRenderer::htmlForPdf(trim($content),$offer,10,null,null,null);
  $expected=App\Views\OfferContentRenderer::applyTextAlign($expected,$align);
  $expected=App\Views\OfferContentRenderer::wrapHtmlBlock($expected,'freight-free-text freight-free-text-'.$side,App\Views\OfferContentRenderer::textAlignStyle($align));
  contactRoleAssert(str_contains($freightHtml,$expected),'Freight '.$side.' text lost existing wrapper/alignment');
  contactRoleAssert($side==='before'?strpos($freightHtml,$expected)<strpos($freightHtml,'123,45'):strpos($freightHtml,$expected)>strpos($freightHtml,'123,45'),'Freight text/price order changed');
 }
}
if($output){
 $reference=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
 $test['sha256']=hash('sha256',json_encode($test,JSON_THROW_ON_ERROR));$before=$contactPdo->queryCount;
 $candidate=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-text-flow'))->render($test);
 contactRoleAssert($contactPdo->queryCount===$before,'PDF renderer read live data');
 foreach(['legacy'=>$reference,'tenant'=>$candidate] as $kind=>$bytes)file_put_contents($output.'/text-flow-'.$flowCase.'-'.$kind.'.pdf',$bytes);
}
echo 'PASS text flow '.$flowCase.': exact complete document HTML, captured data, no live reads.'.PHP_EOL;
