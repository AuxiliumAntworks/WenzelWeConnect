<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Views\OfferServiceOptionsRenderer as Renderer;
use App\Views\ViewRenderer;

$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$block=['id'=>11,'offer_id'=>1,'block_code'=>'surcharge.transit_time'];
$item=['title'=>'Next Day','description'=>'90% aller Stückgutsendungen werden am Folgetag der Abholung in komplett Österreich zugestellt. Sendungen bis max. 6 Europalettenstellplätze bzw. max. 3.000 kg/Sendung.',
    'transit_time'=>'','included'=>true,'countries'=>[], 'scale_rows'=>[
        ['label'=>'Anmeldung der Sendung','runtime'=>'Tag A bis 15 Uhr'],
        ['label'=>'Abholung Ihrer der Sendung','runtime'=>'Tag B im Laufe des Tages'],
        ['label'=>'Teil- & Komplettladungen','runtime'=>'Sendungen sind separat anzumelden'],
    ]];
$stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],
    'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()]];
$adapter=new App\Tenancy\TenantOfferPdfServices();
$render=static fn(array $items):string=>Renderer::pdfHtml($block,$items);
$tenant=static fn(array $items):string=>$adapter->render($stand,$block,$adapter->items($block,['service_options'=>$items]));
$text=static fn(string $html):string=>preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8'));
$html=$render([$item]);
$assert($text($html)===$text($tenant([$item])),'Both PDF paths must retain the same transit information.');
$assert(!str_contains($html,'Aufpreis:')&&!str_contains($html,'Gültig für'),'Included transit acquired extra charges or country labels.');
foreach([$html,Renderer::plain($block,[$item])] as $output) {
    foreach(['Next Day','3.000 kg/Sendung.','Tag A bis 15 Uhr','Tag B im Laufe des Tages','Sendungen sind separat anzumelden'] as $value) {
        $assert(str_contains($output,$value),'Lost transit content: '.$value);
    }
}
$cases=['standard'=>[$item], 'empty'=>[], 'minimal'=>[['title'=>'Vereinbarte Laufzeit','included'=>true,'countries'=>[]]], 'long'=>[]];
$long=$item;$long['title']='Next Day – vereinbarte Laufzeit für empfindliche Sonderbauteile und zusätzliche Abholstellen';
$long['scale_rows']=[];
for($i=1;$i<=40;$i++) $long['scale_rows'][]=['label'=>'Information '.$i.' – Anmeldung und Abholung mit längerer Bezeichnung',
    'runtime'=>'Tag A bis 15 Uhr; Zustellung am folgenden Werktag nach vorheriger Vereinbarung.', 'price'=>'€ 0,00', 'note'=>'Hinweis <Test> & unveränderter Zusatztext.'];
$cases['long']=[$long];
foreach($cases as $name=>$items) {
    $legacy=$render($items);$captured=$tenant($items);
    $assert($text($legacy)===$text($captured),'Content differs for '.$name);
    if($name==='empty')$assert($legacy===''&&$captured==='','Empty transit emits markup.');
    if($name==='long')$assert(str_contains($legacy,'Hinweis &lt;Test&gt; &amp;'),'Detail escaping lost.');
}
if(isset($argv[1])) {
    $css=(new ViewRenderer())->render('offers/pdf/styles',['settings'=>['font_size_heading'=>12], 'marginLeft'=>20,'marginRight'=>20,
        'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2]);
    $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-transit-layout-mpdf','default_font'=>'dejavusans','margin_left'=>20,'margin_right'=>20]);
    $pdf->simpleTables=true;$pdf->shrink_tables_to_fit=1;
    $pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
    $intro='<h3>1.3 Laufzeiten</h3><p>Die Laufzeiten der Sendungen ist wie folgt definiert. Sollten Sie andere Laufzeiten wünschen, finden Sie die weiteren Möglichkeiten, sofern möglich, im Punkt <b>Zusatzleistungen</b>.</p>';
    $pdf->WriteHTML($intro.$html.'<h3>1.4 Zusatzleistungen</h3><p>Zusatzleistungen werden nach tatsächlichem Aufwand und nach Vereinbarung verrechnet.</p>');
    $pdf->AddPage();$pdf->WriteHTML('<h3>Erfasster Mandantenstand</h3>'.$tenant([$item]));
    $pdf->AddPage();$pdf->WriteHTML('<h3>Lange Inhalte / Seitenumbruch</h3>'.$render([$long]));
    $pdf->AddPage();$pdf->WriteHTML('<h3>Wenige Angaben</h3>'.$render($cases['minimal']));
    $pdf->WriteHTML('<div style="height:185mm"></div>'.$html.'<p>Folgeabschnitt bleibt sichtbar.</p>');
    $pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
    $native=new App\Pdf\SimplePdf();$native->addPage();$native->heading('1.3 Laufzeiten');$native->paragraph(Renderer::plain($block,[$item]));
    file_put_contents($argv[1].'.native.pdf',$native->output());
}
echo "Transit PDF layout: both render paths, all contents, escaping, empty/minimal/long cases and plain fallback passed.\n";
