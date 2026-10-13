<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferServiceCatalogService as Catalog;
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;
$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$mode = 'percent_freight_surcharge';
$label = '% Aufschlag auf die Frachtkosten';
$assert(Options::priceModeAllowed($mode), 'New freight surcharge rejected.');
$assert(!Options::priceModeAllowed($mode.'_invalid'), 'Invalid mode accepted.');
$assert(str_contains(Renderer::priceModeOptionsHtml($mode), '<option value="'.$mode.'" selected>'.$label.'</option>'), 'New mode absent from shared selector.');
$serviceOptionsPdo->exec("UPDATE offer_service_options SET price_mode='$mode', price_value='8.50', minimum_value='25' WHERE id=3");
$assert(Catalog::byId(3)['price_mode'] === $mode, 'Catalog loses surcharge mode.');
$block = ['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$snapshot = Options::additionalServicesSnapshotForBlock($block);
$assert(count($snapshot) === 1 && $snapshot[0]['price_mode'] === $mode && $snapshot[0]['minimum_value'] === '25.00', 'Catalog takeover loses surcharge/minimum.');
$saved = Options::optionsFromPost(['service_title'=>['Frachtaufschlag <Test>'], 'service_price_mode'=>[$mode], 'service_price_value'=>['8,5'], 'service_minimum_value'=>['25'], 'service_category_codes_text'=>['ltl'], 'service_countries_text'=>['AT']]);
$data = ['service_options_source'=>'offer_snapshot','service_options'=>$saved];
logisticsTestData(10, $data);
$reloaded = json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true);
$items = Options::outputItems($block,$reloaded);
$assert($items[0]['price_mode'] === $mode && $items[0]['price_value'] === '8.50' && $items[0]['minimum_value'] === '25.00', 'Saved snapshot changed.');
$expected = '8,50 '.$label.', mind. € 25,00';
$assert(Renderer::priceLabel($items[0]) === $expected, 'Price/minimum display incorrect.');
foreach ([Renderer::pdfHtml($block,$items),Renderer::plain($block,$items)] as $output) { $assert(str_contains(preg_replace('/\s+/u', ' ', strip_tags(str_replace('</div>', ' </div>', $output))),$expected), 'Output loses surcharge basis.'); }
$form = Renderer::optionsFormHtml(Options::formData($items,'service',$block,$data));
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$form,LIBXML_NOERROR|LIBXML_NOWARNING);$xpath=new DOMXPath($dom);
$assert($xpath->query('//select[@name="service_price_mode[0]"]/option[@value="'.$mode.'" and @selected]')->length === 1, 'Editor loses selected mode.');
$assert(str_contains($form,'Frachtaufschlag &lt;Test&gt;'), 'Title escaping lost.');
$assert(Renderer::priceLabel(['price_mode'=>$mode,'price_value'=>'0']) === '0,00 '.$label, 'Zero percentage treated as absent.');
$assert(Renderer::priceLabel(['price_mode'=>$mode,'price_value'=>'']) === 'kein Aufpreis', 'Empty amount changed.');
$assert(Renderer::priceLabel(['price_mode'=>'percent_freight','price_value'=>'8.5','minimum_value'=>'25']) === '8,50 % der Frachtkosten, mind. € 25,00', 'Legacy freight percentage changed.');
$assert(Renderer::priceLabel(['price_mode'=>'percent','price_value'=>'8.5']) === '8,50 % je Lieferung', 'Legacy delivery percentage changed.');
$extract=new ReflectionMethod(App\Services\CustomerPriceListService::class,'offerItems');
$assert($extract->invoke(null,$serviceOptionsPdo,1,'EUR') === [], 'Percentage misinterpreted as fixed EUR price.');
$stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]], 'parties'=>['recipient'=>['id'=>1]], 'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()], 'destination_countries'=>['AT'=>'Österreich']];
$adapter=new App\Tenancy\TenantOfferPdfServices();
$captured=$adapter->render($stand,$block,$adapter->items($block,$data));
$assert(str_contains($captured,'Aufschlag auf die Frachtkosten, mind. € 25,00'), 'Tenant PDF loses surcharge/minimum.');
if ($dir=getenv('SERVICE_SURCHARGE_PDF_DIR')) {
    if (!is_dir($dir)) mkdir($dir,0700,true);
    $visual=$items;
    $visual[]=Options::normalizeItem(['title'=>'Bestehender Frachtkostenanteil','price_mode'=>'percent_freight','price_value'=>'25','countries'=>['AT']]);
    $visual[]=Options::normalizeItem(['title'=>'Synthetische Zusatzleistung mit besonders langer Beschreibung und Mindestbetrag','price_mode'=>$mode,'price_value'=>'125.50','minimum_value'=>'1500.50','description'=>'Lange synthetische Beschreibung zur Prüfung des unveränderten Tabellenumbruchs.','countries'=>['AT']]);
    foreach (['legacy'=>Renderer::pdfHtml($block,$visual,['AT'=>'Österreich']), 'tenant'=>$adapter->render($stand,$block,$visual)] as $name=>$body) {
        $pdf=new Mpdf\Mpdf(['tempDir'=>$dir.'/mpdf','format'=>'A4']);
        $pdf->WriteHTML('<style>.pdf-table-numeric{text-align:right} body{font-family:dejavusans}</style>'.$body);
        $pdf->Output($dir.'/'.$name.'.pdf',Mpdf\Output\Destination::FILE);
    }
}
echo "offer service freight surcharge test passed\n";
