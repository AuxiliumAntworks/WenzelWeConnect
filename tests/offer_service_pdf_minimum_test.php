<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$assert = static function(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$block = ['id'=>10, 'offer_id'=>1, 'block_code'=>'surcharge.additional_services'];
$item = Options::normalizeItem(['title'=>'Nachnahmeprovision', 'price_mode'=>'percent',
    'price_value'=>'1', 'minimum_value'=>'15', 'countries'=>['AT']]);
$expected = '1,00 % je Lieferung, mind. € 15,00';
$assert(Renderer::priceLabel($item) === $expected, 'Saved percentage minimum missing.');
foreach (['15,25'=>'15,25', '0'=>'0,00', ''=>''] as $minimum=>$display) {
    $copy=$item; $copy['minimum_value']=(string)$minimum;
    $assert(Renderer::priceLabel($copy) === '1,00 % je Lieferung'.($display===''?'':', mind. € '.$display), 'Minimum formatting changed.');
}
$copy=$item; $copy['price_mode']='percent_freight';
$assert(Renderer::priceLabel($copy)==='1,00 % der Frachtkosten, mind. € 15,00', 'Freight minimum changed.');
$copy=$item; $copy['price_note']='zzgl. Hinweis <Test>';
$assert(Renderer::priceLabel($copy)===$expected.' zzgl. Hinweis <Test>', 'Price note lost.');
$assert(Renderer::priceLabel($copy, 'zzgl. erfasster Bezug')===$expected.' zzgl. erfasster Bezug', 'Captured reference lost.');
$copy=$item; $copy['price_value']='';
$assert(Renderer::priceLabel($copy)==='kein Aufpreis', 'Empty price behavior changed.');
$copy=$item; $copy['price_mode']='on_request';
$assert(Renderer::priceLabel($copy)==='auf Anfrage möglich', 'On-request behavior changed.');

// Save/reload the same form fields against isolated SQLite, preserving the minimum.
$saved=Options::optionsFromPost(['service_title'=>[$item['title']], 'service_price_mode'=>['percent'],
    'service_price_value'=>['1.00'], 'service_minimum_value'=>['15.00'], 'service_countries_text'=>['AT'], 'service_category_codes_text'=>['ltl']]);
logisticsTestData(10, ['service_options_source'=>'offer_snapshot','service_options'=>$saved]);
$data=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
$items=Options::outputItems($block,$data);
$html=Renderer::pdfHtml($block,$items,['AT'=>'Österreich']);
$plain=Renderer::plain($block,$items,['AT'=>'Österreich']);
$assert(str_contains($html,$expected) && str_contains($plain,$expected), 'Saved minimum lost in PDF output.');
$included=$items; $included[0]['included']=true;
$assert(!str_contains(Renderer::pdfHtml($block,$included,['AT'=>'Österreich']),'mind.'), 'Included service charged a minimum.');

$stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],
    'parties'=>['recipient'=>['id'=>1]], 'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],
    'destination_countries'=>['AT'=>'Österreich']];
$adapter=new App\Tenancy\TenantOfferPdfServices();
$captured=$adapter->render($stand,$block,$adapter->items($block,$data));
$assert(str_contains($captured,$expected), 'Captured tenant PDF lost percentage minimum.');

if ($dir=getenv('SERVICE_MINIMUM_PDF_DIR')) {
    if (!is_dir($dir)) mkdir($dir,0700,true);
    // Representative seven-row section; no operational offer or database is used.
    $visual=[];
    foreach ([['Waren-Rücksendungen','percent_freight','25','',''],
        ['Zustellung an Privatempfänger / B2C','percent','25','','zzgl. Telefonisches Aviso'],
        ['Nachnahmeprovision','percent','1','15',''],
        ['Telefonisches Aviso','absolute','7.40','','Avisierung Ihrer Sendung durch Disposition oder Fahrer'],
        ['Abtragen von Waren','man_15','12.50','',''],
        ['Erneute Zustellung','percent_freight','75','','Prozentual nach Frachtkostentabelle'],
        ['Zeitfenster-Buchung','absolute','12.50','','']] as [$title,$mode,$price,$minimum,$description]) {
        $visual[]=Options::normalizeItem(['title'=>$title,'price_mode'=>$mode,'price_value'=>$price,
            'minimum_value'=>$minimum,'description'=>$description,'countries'=>['AT']]);
    }
    foreach (['legacy'=>Renderer::pdfHtml($block,$visual,['AT'=>'Österreich']),
        'tenant'=>$adapter->render($stand,$block,$visual)] as $name=>$body) {
        $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-service-minimum-mpdf','default_font'=>'dejavusans']);
        $pdf->WriteHTML('<h3>Zusatzleistungen</h3>'.$body);
        $pdf->Output($dir.'/'.$name.'.pdf',Mpdf\Output\Destination::FILE);
    }
    $pdf=new App\Pdf\SimplePdf(); $pdf->addPage(); $pdf->heading('Zusatzleistungen');
    $pdf->paragraph(Renderer::plain($block,$visual,['AT'=>'Österreich']));
    file_put_contents($dir.'/native.pdf',$pdf->output());
}
echo "Service PDF minimum: percentage/freight, empty/zero values, notes, included/requested services, SQLite roundtrip and both PDF paths passed.\n";
