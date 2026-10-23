<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
use App\Views\OfferPdfDocumentRenderer as Renderer;
use App\Services\OfferPdfGenerationService as Generation;
$offer=pdfGenerationTestOffer();
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT)');
$contactPdo->exec("INSERT INTO offer_templates VALUES(101,'separate'),(102,NULL)");
$items=[
 ['title'=>'Avisierung','description'=>'Abstimmung vor Zustellung.','price_mode'=>'absolute','price_value'=>'10','countries'=>[]],
 ['title'=>'Inselzuschlag mit langer Leistungsbezeichnung für Sonderzustellungen','service_type'=>'surcharge','description'=>str_repeat('Die vereinbarten Bedingungen bleiben vollständig lesbar. ',5),'price_mode'=>'on_request','price_value'=>'','countries'=>['AT']],
 ['title'=>'Mautzuschlag','service_type'=>'surcharge','description'=>'Für die vereinbarte Strecke.','price_mode'=>'per_package','price_value'=>'0.92','countries'=>[]],
 ['title'=>'Zuschlag mit Mindestbetrag','service_type'=>'surcharge','description'=>'Prozenttarif mit Mindestbetrag.','price_mode'=>'percent_freight','price_value'=>'8.50','minimum_value'=>'25','countries'=>[]],
];
for($i=1;$i<=12;$i++)$items[]=array_replace($items[2],['title'=>'Weiterer Zuschlag '.sprintf('%02d',$i),'description'=>str_repeat('Langer Hinweis mit vollständigem Inhalt und unveränderten Bedingungen. ',3)]);
$rows=['blocks'=>[pdfDocumentTestBlock('surcharge.additional_services','Zusatzleistungen','service_options',[],['id'=>999,'offer_id'=>$offer['id'],'display_number'=>'3','content'=>'','_serviceItems'=>$items,'_serviceCountryOptions'=>['AT'=>'Österreich']])],'freight'=>[]];
$settings=['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16];
foreach([101=>'annual',102=>'daily'] as $template=>$name){
 $offer['template_id']=$template;
 $body=Renderer::bodyHtml($offer,$rows,$settings,104);
 contactRoleAssert(substr_count($body,'service-options-compact')===2,'Expected additional and surcharge tables');
 contactRoleAssert(strpos($body,'Avisierung')<strpos($body,'<h4>Zuschläge</h4>'),'Wrong section order');
 foreach(['auf Anfrage möglich','0,92','8,50','mind. € 25,00','Weiterer Zuschlag 12'] as $value)contactRoleAssert(str_contains($body,$value),'Missing tariff/content: '.$value);
 if(isset($argv[1]))file_put_contents($argv[1].'/'.$name.'.pdf',Generation::render($contactPdo,$offer,$rows,$settings,null,104));
}
$plain=App\Views\OfferServiceOptionsRenderer::plain($rows['blocks'][0],$items,['AT'=>'Österreich']);
contactRoleAssert(substr_count($plain,"Zuschläge\n")===1 && str_contains($plain,'Weiterer Zuschlag 12'),'Native fallback lost section or values');
if(isset($argv[1])){
 $native=new App\Pdf\SimplePdf();$native->addPage();$native->heading('Zusatzleistungen');$native->paragraph($plain);
 file_put_contents($argv[1].'/native.pdf',$native->output());
}
echo "Surcharge PDFs: annual/daily document integration, separate tables, long rows, EUR/percent/minimum/on-request tariffs and native fallback passed.\n";
