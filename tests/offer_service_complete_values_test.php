<?php
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferServiceOptionsService as O;
use App\Views\OfferServiceOptionsRenderer as R;
$assert=static function($v,$m){if(!$v)throw new RuntimeException($m);};
$insert->execute([30,'Verknüpfte Leistung','additional_service','ltl','["AT"]','10',1]);
$item=O::normalizeItem(['title'=>'Vollständige Zusatzleistung','description'=>'Beschreibung mit <Sonderzeichen>', 'transit_time'=>'48 Stunden', 'price_mode'=>'percent', 'price_value'=>'1', 'minimum_value'=>'15', 'linked_service_option_id'=>30,'price_note'=>'Separater Preistext', 'countries'=>['AT'],'category_codes'=>['ltl'], 'scale_rows'=>array_map(static fn($i)=>['label'=>'Staffel '.$i,'runtime'=>$i.' Tage','price'=>'€ '.$i.',00','note'=>'Staffelhinweis '.$i],range(1,70))]);
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$data=['service_options_source'=>'offer_snapshot','service_options'=>[$item]];
$form=R::optionsFormHtml(O::formData([$item],'service',$block,$data));
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$form);$xp=new DOMXPath($dom);
$assert($xp->query('//select[@name="service_linked_service_option_id[0]"]/option[@value="30" and @selected]')->length===1,'Reference not editable/selected');
$assert($xp->query('//input[@name="service_price_note[0]" and not(@type="hidden")]')->length===1,'Price note hidden');
$pairs=[];foreach($xp->query('//details[@data-service-row][1]//input[@name]|//details[@data-service-row][1]//select[@name]|//details[@data-service-row][1]//textarea[@name]') as $f){$v=$f->tagName==='textarea'?$f->textContent:$f->getAttribute('value');if($f->tagName==='select')$v=$xp->query('option[@selected]',$f)->item(0)?->getAttribute('value')??'0';$pairs[]=urlencode($f->getAttribute('name')).'='.urlencode($v);}
parse_str(implode('&',$pairs),$post);$saved=O::optionsFromPost($post);$assert($saved===[$item],'Fields lost in POST');
logisticsTestData(10,['service_options_source'=>'offer_snapshot','service_options'=>$saved]);
$loaded=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true);
$items=O::outputItems($block,$loaded);
$html=R::pdfHtml($block,$items,['AT'=>'Österreich']);$plain=R::plain($block,$items,['AT'=>'Österreich']);
$stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],'destination_countries'=>['AT'=>'Österreich'],'service_references'=>['tenant_id'=>1,'items'=>[30=>['id'=>30,'title'=>'Erfasste Verknüpfung']]]];
$adapter=new App\Tenancy\TenantOfferPdfServices();$tenant=$adapter->render($stand,$block,$adapter->items($block,$loaded));
foreach([$html,$plain,$tenant] as $output)foreach(['48 Stunden','1,00 % je Lieferung, mind. € 15,00','Separater Preistext','Staffel 1','Staffelhinweis 70','Österreich'] as $text)$assert(str_contains($output,$text),'Missing output '.$text);
$assert(str_contains($tenant,'Erfasste Verknüpfung')&&!str_contains($tenant,'Verknüpfte Leistung'),'Captured reference replaced');
foreach(['on_request','absolute'] as $mode){$copy=$item;$copy['price_mode']=$mode;$copy['price_value']='';$label=R::priceLabel($copy);$assert(str_contains($label,'Separater Preistext')&&str_contains($label,'Verknüpfte Leistung'),'Note/reference missing without amount');}
if($dir=getenv('SERVICE_COMPLETE_PDF_DIR')){if(!is_dir($dir))mkdir($dir,0700,true);foreach(['legacy'=>$html,'tenant'=>$tenant] as $name=>$body){$pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-complete-mpdf','default_font'=>'dejavusans']);$pdf->WriteHTML('<h2>Zusatzleistungen</h2>'.$body);$pdf->Output($dir.'/'.$name.'.pdf',Mpdf\Output\Destination::FILE);}$pdf=new App\Pdf\SimplePdf();$pdf->addPage();$pdf->heading('Zusatzleistungen');$pdf->paragraph($plain);file_put_contents($dir.'/native.pdf',$pdf->output());}
echo "Complete services: visible fields, exact POST/SQLite roundtrip, minimum/reference/note/runtime/all 70 scales, legacy/tenant/native output passed.\n";
