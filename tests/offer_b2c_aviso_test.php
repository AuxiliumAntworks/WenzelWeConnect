<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;
$assert=static function(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);};
$insert->execute([20,'Zustellung an Privatempfänger / B2C','additional_service','ltl','["AT"]','25',1]);
$insert->execute([21,'Telefonisches Aviso','additional_service','ltl','["AT"]','10.40',1]);
$serviceOptionsPdo->exec("UPDATE offer_service_options SET price_mode='percent',linked_service_option_id=21,price_note='zzgl. Avisogebühr' WHERE id=20");
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$items=Options::additionalServicesSnapshotForBlock($block);
$item=array_values(array_filter($items,static fn(array $r):bool=>str_contains($r['title'],'B2C')))[0];
$expected='25,00 % je Lieferung zzgl. Telefonisches Aviso';
$row=Renderer::rowHtml($item,0,'service',true);
$assert(str_contains($row,$expected),'B2C accordion hides linked Aviso.');
$assert(str_contains($row,'data-service-reference="zzgl. Telefonisches Aviso"'),'Client summary lacks the resolved reference.');
$data=['service_options_source'=>'offer_snapshot','service_options'=>[$item]];
$form=Renderer::optionsFormHtml(Options::formData([$item],'service',$block,$data));
$assert(str_contains($form,'data-service-reference="zzgl. Telefonisches Aviso">Zustellung an Privatempfänger / B2C · '.$expected),'Catalog choice hides Aviso.');
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$row);$xp=new DOMXPath($dom);$pairs=[];
foreach($xp->query('//input[@name]|//select[@name]|//textarea[@name]') as $field){
 $value=$field->tagName==='textarea'?$field->textContent:$field->getAttribute('value');
 if($field->tagName==='select')$value=$xp->query('option[@selected]',$field)->item(0)?->getAttribute('value')??'';
 $pairs[]=urlencode($field->getAttribute('name')).'='.urlencode($value);
}
parse_str(implode('&',$pairs),$post);$saved=Options::optionsFromPost($post);
$assert($saved===[$item],'Save lost the linked service or price note.');
$data['service_options']=$saved;
$serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10')->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
$loaded=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
$output=Options::outputItems($block,$loaded);$html=Renderer::pdfHtml($block,$output,['AT'=>'Österreich']);$plain=Renderer::plain($block,$output,['AT'=>'Österreich']);
$assert(str_contains($html,$expected)&&str_contains($plain,$expected),'PDF output lost the saved Aviso.');
$note=$item;$note['linked_service_option_id']=0;$note['price_note']='zzgl. Telefonisches Aviso <Hinweis>';
$assert(str_contains(Renderer::rowHtml($note,0,'service',true),'zzgl. Telefonisches Aviso &lt;Hinweis&gt;'),'Free note missing or unsafe.');
$historical=$item;$historical['linked_service_option_id']=0;$historical['price_note']='';
$assert(Renderer::priceLabel($historical)==='25,00 % je Lieferung','Historical copy was silently reconstructed from its title.');
if(isset($argv[1])){
 $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-aviso-mpdf','default_font'=>'dejavusans']);$pdf->WriteHTML('<h2>Zusatzleistungen</h2>'.$html);$pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
 $native=new App\Pdf\SimplePdf();$native->addPage();$native->heading('Zusatzleistungen');$native->paragraph($plain);file_put_contents($argv[1].'.native.pdf',$native->output());
}
echo "B2C Aviso: accordion/catalog, safe note, unchanged historical copy, exact form roundtrip, SQLite persistence and both PDF contents passed.\n";
