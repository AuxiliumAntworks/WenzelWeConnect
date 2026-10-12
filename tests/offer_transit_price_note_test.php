<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Views\OfferServiceOptionsRenderer as Renderer;
use App\Views\ViewRenderer;
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],
    'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],
    'service_references'=>['tenant_id'=>1,'items'=>[3=>['id'=>3,'title'=>'Gespeicherte Ladehilfe']]]];
$adapter=new App\Tenancy\TenantOfferPdfServices();
$base=['title'=>'Next Day Direct','source_service_id'=>1,'description'=>'Garantierte Zustellung am nächsten Werktag bis 18:00 Uhr.',
    'price_mode'=>'absolute','price_value'=>'23.92','price_note'=>'Nur nach Vereinbarung <Test> & Bestätigung.','countries'=>[]];
$items=[];
foreach ([1, 0] as $sourceServiceId) {
foreach(['absolute','percent_freight','percent','per_booking','per_aviso','per_time_slot_booking','man_15','man_30','man_hour','on_request'] as $mode) {
    $item=array_replace($base,['source_service_id'=>$sourceServiceId,'price_mode'=>$mode,'title'=>'Leistung '.$mode,'minimum_value'=>'15']);$items[]=$item;
    foreach(['legacy','tenant'] as $path) {
        $reads=$serviceOptionsPdo->catalogReads;
        $html=$path==='legacy'?Renderer::pdfHtml($block,[$item]):$adapter->render($stand,$block,[$item]);
        $assert($reads===$serviceOptionsPdo->catalogReads,'Unlinked rendering read the live catalog.');
        $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
        $cell=$xp->query('//td[@class="'.($sourceServiceId ? 'transit-price-cell' : 'pdf-table-numeric').'"]')->item(0);
        $assert($cell!==null,'Missing right-aligned transit price cell.');
        $lines=$xp->query('./div',$cell);$assert($lines->length===($mode==='on_request'?2:3),'Amount, unit and note must be separate lines.');
        $assert($lines->item($lines->length-1)->textContent===$base['price_note'],'Note content or escaping changed.');
        if($mode==='absolute') { $assert($lines->item(0)->textContent==='€ 23,92','Amount must stand alone.'); $assert($lines->item(1)->textContent==='je Lieferung','Unit must appear below amount.'); }
        $assert(trim(implode(' ',array_map(static fn($node)=>$node->textContent,iterator_to_array($lines))))===Renderer::priceLabel($item),'Price or minimum lost.');
    }
}
}
$linked=array_replace($base,['linked_service_option_id'=>3]);
$reads=$serviceOptionsPdo->catalogReads;$html=$adapter->render($stand,$block,[$linked]);
$assert($reads===$serviceOptionsPdo->catalogReads,'Snapshot rendering consulted live catalog.');
$assert(str_contains($html,'zzgl. Gespeicherte Ladehilfe · Nur nach Vereinbarung &lt;Test&gt; &amp; Bestätigung.'),'Captured reference/note lost.');
$without=array_replace($base,['price_note'=>'']);
$assert(substr_count(Renderer::pdfHtml($block,[$without]),'class="transit-price-note"')===1,'Unit required even without a free note.');
$noPrice=array_replace($without,['price_value'=>'']);
$assert(!str_contains(Renderer::pdfHtml($block,[$noPrice]),'class="transit-price-note"'),'Empty price and note create a blank line.');
$included=array_replace($base,['included'=>true]);
$assert(str_contains(Renderer::pdfHtml($block,[$included]),'im Angebot enthalten · kein Aufpreis'),'Included price changed.');
$additional=array_replace($base,['source_service_id'=>0,'price_mode'=>'per_aviso','price_value'=>'1.20']);
$assert(str_contains(Renderer::pdfHtml($block,[$additional]),'class="transit-price-amount"'),'Additional services must reuse the transit price pattern.');
foreach([Renderer::pdfHtml($block,[$additional]),$adapter->render($stand,$block,[$additional])] as $additionalHtml) {
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$additionalHtml);$xp=new DOMXPath($dom);
    $assert($xp->query('//th[@class="pdf-table-numeric"]')->length===1,'Additional price header must align right.');
    $cell=$xp->query('//td[@class="pdf-table-numeric"]')->item(0);
    $assert($cell!==null && $xp->query('./div',$cell)->item(0)->textContent==='€ 1,20' && $xp->query('./div',$cell)->item(1)->textContent==='je Aviso','Aviso amount and unit must occupy separate lines.');
    $assert($cell!==null && implode(' ',array_map(static fn($node)=>$node->textContent,iterator_to_array($xp->query('./div',$cell))))===Renderer::priceLabel($additional),'Additional price must align right without content changes.');
}
$assert(str_contains(Renderer::plain($block,[$additional]),Renderer::priceLabel($additional)),'Additional fallback lost price/note.');
$plain=Renderer::plain($block,[$base]);
$assert(str_contains($plain,Renderer::priceLabel($base)),'Fallback lost price/note.');
if(isset($argv[1])) {
    $css=(new ViewRenderer())->render('offers/pdf/styles',['settings'=>['font_size_heading'=>12], 'marginLeft'=>20,'marginRight'=>20,
        'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2]);
    $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-transit-price-mpdf','default_font'=>'dejavusans','margin_left'=>20,'margin_right'=>20]);
    $pdf->simpleTables=true;$pdf->shrink_tables_to_fit=1;$pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->WriteHTML(Renderer::pdfHtml($block,array_merge([$base,$without,$included,$linked],[$additional])));
    $pdf->AddPage();$pdf->WriteHTML('<h3>Gespeicherter Mandantenstand</h3>'.$adapter->render($stand,$block,array_merge($items,[$linked])));
    $long=array_replace($base,['title'=>'Lange Laufzeitbeschreibung für besondere Transporte','price_note'=>str_repeat('Langer Hinweis mit unveränderten Angaben zur vereinbarten Laufzeit. ',12)]);
    $pdf->AddPage();$pdf->WriteHTML('<h3>Lange Hinweise / Seitenumbrüche</h3>'.Renderer::pdfHtml($block,array_fill(0,12,$long)));
    $pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
    $native=new App\Pdf\SimplePdf();$native->addPage();$native->heading('Weitere Laufzeiten');$native->paragraph($plain);file_put_contents($argv[1].'.native.pdf',$native->output());
}
echo "Transit/additional price/note: price modes, minimum, notes, escaping, captured references without catalog reads, empty/included and fallback passed.\n";
