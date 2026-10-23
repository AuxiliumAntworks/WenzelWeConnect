<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferServiceOptionsService as Options;
use App\Services\OfferServiceParameterTexts as Texts;
use App\Services\OfferServiceCatalogService as Catalog;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$assert = static function(bool $ok, string $why): void { if (!$ok) throw new RuntimeException($why); };
$defaults = Texts::defaults();
$legacy = array_diff_key($defaults, array_flip(['percent_collection','absolute_collection','percent_goods_value']));
$legacy['absolute']['text'] = '€ {betrag} historischer Tarif';
$upgraded = Texts::snapshot($legacy);
$assert(array_intersect_key($upgraded, $legacy) === $legacy, 'Existing captured texts changed');
$bad = $legacy; unset($bad['percent']);
try { Texts::validate($bad); throw new RuntimeException('Incomplete text set accepted'); } catch (DomainException) {}
$block = ['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$pdfItems = [];
foreach (['percent_goods_value'=>'% vom Warenwert','percent_collection'=>'% des einzuhebenden Betrags','absolute_collection'=>'€ des einzuhebenden Betrags'] as $mode=>$label) {
    $expected = $mode === 'percent_goods_value' ? '8,50 % vom Warenwert, mind. € 15,00' : ($mode === 'percent_collection' ? '8,50 % des einzuhebenden Betrags, mind. € 15,00' : '€ 8,50 des einzuhebenden Betrags');
    $assert(str_contains(Renderer::priceModeOptionsHtml($mode), '<option value="'.$mode.'" selected>'.$label.'</option>'), 'Selection missing');
    $serviceOptionsPdo->prepare('UPDATE offer_service_options SET price_mode=?,minimum_value=? WHERE id=3')->execute([$mode,'15']);
    $assert(Catalog::byId(3)['price_mode'] === $mode, 'Catalog mode lost');
    $snapshot = Options::additionalServicesSnapshotForBlock($block);
    $assert($snapshot[0]['price_mode'] === $mode, 'Takeover lost mode');
    $saved = Options::optionsFromPost(['service_title'=>['Nachnahme'],'service_price_mode'=>[$mode],'service_price_value'=>['8,5'],'service_minimum_value'=>['15'],'service_price_texts'=>[json_encode($legacy)],'service_category_codes_text'=>['ltl'],'service_countries_text'=>['AT']]);
    logisticsTestData(10, ['service_options_source'=>'offer_snapshot','service_options'=>$saved]);
    $data = json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(), true);
    $items = Options::outputItems($block, $data);
    $assert(Renderer::priceLabel($items[0]) === $expected, 'Save/reload lost tariff');
    $assert(Renderer::priceLabel(Options::normalizeItem($items[0])) === $expected, 'Copy lost tariff');
    $assert(Renderer::priceLabel(['price_mode'=>$mode,'price_value'=>'']) === 'kein Aufpreis', 'Empty amount changed');
    $assert(str_contains(Renderer::priceLabel(['price_mode'=>$mode,'price_value'=>'0']), '0,00'), 'Zero amount lost');
    $html = Renderer::optionsFormHtml(Options::formData($items, 'service', $block, $data));
    $assert(str_contains($html, '<option value="'.$mode.'" selected>'), 'Reloaded editor lost selected mode');
    $adapter = new App\Tenancy\TenantOfferPdfServices();
    $stand = ['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],'destination_countries'=>['AT'=>'Österreich']];
    foreach ([Renderer::pdfHtml($block,$items), Renderer::plain($block,$items), $adapter->render($stand,$block,$adapter->items($block,$data))] as $output) {
        $text = preg_replace('/\s+/u',' ',strip_tags(str_replace('</div>',' </div>',$output)));
        $assert(str_contains($text,$expected), 'PDF/text tariff mismatch: '.$text);
    }
    $method = new ReflectionMethod(App\Services\CustomerPriceListService::class,'offerItems');
    $prices = array_values(array_filter($method->invoke(null,$serviceOptionsPdo,1,'EUR'),static fn(array $row): bool => $row['title'] === 'Nachnahme'));
    $assert($mode !== 'absolute_collection' ? count($prices) === 0 : count($prices) === 1 && $prices[0]['unit_label'] === 'des einzuhebenden Betrags' && $prices[0]['unit_price'] === 8.5, 'Price list lost unit or treated percentage as EUR');
    $custom = $defaults; $custom[$mode]['text'] = '{betrag} Nachnahme nach Vereinbarung';
    $assert(str_contains(Renderer::priceLabel(Texts::capture($items[0],$custom)), '8,50 Nachnahme nach Vereinbarung'), 'Editable text ignored');
    $pdfItems[] = $items[0];
}
if ($dir = getenv('SERVICE_PARAMETER_PDF_DIR')) {
    if (!is_dir($dir)) mkdir($dir,0700,true);
    $pdf = new Mpdf\Mpdf(['tempDir'=>$dir.'/mpdf','format'=>'A4']);
    $pdf->WriteHTML('<style>body{font-family:dejavusans}.pdf-table-numeric{text-align:right}</style>'.Renderer::pdfHtml($block,$pdfItems,['AT'=>'Österreich']));
    $pdf->Output($dir.'/collection.pdf',Mpdf\Output\Destination::FILE);
}
echo "collection parameter roundtrip, snapshots, selection, output and price list passed\n";
