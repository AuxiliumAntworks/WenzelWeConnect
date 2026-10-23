<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferServiceParameterTexts as Texts;
use App\Services\OfferServiceCustomParameter as Custom;
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;
function customAssert(bool $pass, string $message): void { if (!$pass) throw new RuntimeException($message); }
$eur='custom_eur_'.str_repeat('a',24);$percent='custom_percent_'.str_repeat('b',24);
$values=Texts::defaults()+[$eur=>Custom::definition($eur,['label'=>'Je Palette','unit'=>'je Palette']),$percent=>Custom::definition($percent,['label'=>'Warenversicherung','unit'=>'vom Warenwert'])];
$serviceOptionsPdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, is_active INT)');
$serviceOptionsPdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)')->execute([Texts::KEY,json_encode($values)]);
$serviceOptionsPdo->query('ALTER TABLE offer_service_options ADD COLUMN custom_price_mode TEXT');
$serviceOptionsPdo->prepare('UPDATE offer_service_options SET custom_price_mode=?,price_mode=?,price_value=?,minimum_value=? WHERE id=3')->execute([$percent,'percent_freight','8.5','25']);
$catalog=App\Services\OfferServiceCatalogService::centralServices();
$catalog=array_column($catalog,null,'id');
customAssert($catalog[3]['price_mode']===$percent,'Catalog loses custom key');
customAssert(Renderer::priceLabel($catalog[3])==='8,50 % vom Warenwert, mind. € 25,00','Catalog output');
$legacyBlock=Texts::defaults();
customAssert(Texts::capture($catalog[3],$legacyBlock)['price_texts'][$percent] === $values[$percent],'Catalog import into older block');
foreach ([$eur,$percent] as $mode) {
 $item=Texts::capture(['title'=>'Synthetische Leistung','price_mode'=>$mode,'price_value'=>'8,5','minimum_value'=>'25','countries'=>['AT']],$values);
 $row=Options::normalizeItem($item);
 $price=$mode===$eur?'€ 8,50 je Palette':'8,50 % vom Warenwert, mind. € 25,00';
 customAssert(Renderer::priceLabel($row)===$price,'Price rendering');
 logisticsTestData(10,['service_options'=>[$row],'service_options_source'=>'offer_snapshot']);
 $loaded=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true);
 customAssert(Renderer::priceLabel(Options::normalizeOptions($loaded)[0])===$price,'Actual offer DB roundtrip');
 customAssert(str_contains(Renderer::plain(['block_code'=>'surcharge.additional_services'],[$row]),$price),'Plain output');
 $pdf=(new App\Tenancy\TenantOfferPdfServices())->items(['block_code'=>'surcharge.additional_services'],$loaded);
 customAssert(Renderer::priceLabel($pdf[0])===$price,'Tenant PDF saved inputs');
 $block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
 $html=Renderer::pdfHtml($block,[$row]);
 $pdfText=preg_replace('/\s+/u',' ',strip_tags(str_replace('</div>',' </div>',$html)));
 customAssert(str_contains($pdfText,$price),'HTML PDF output');
 $stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],'destination_countries'=>['AT'=>'Österreich']];
 $tenantHtml=(new App\Tenancy\TenantOfferPdfServices())->render($stand,$block,$pdf);
 customAssert(str_contains(preg_replace('/\s+/u',' ',strip_tags(str_replace('</div>',' </div>',$tenantHtml))),$price),'Tenant PDF rendering');
 $extract=new ReflectionMethod(App\Services\CustomerPriceListService::class,'offerItems');
 $prices=$extract->invoke(null,$serviceOptionsPdo,1,'EUR');
 $own=array_values(array_filter($prices,static fn($item)=>$item['title']==='Synthetische Leistung'));
 customAssert($mode===$eur ? count($own)===1 && $own[0]['unit_label']==='je Palette' && $own[0]['unit_price']===8.5 : count($own)===0,'Customer price list EUR unit / percent exclusion');

 $html=Renderer::rowHtml($row,0,'service',true);
 customAssert(str_contains($html,'value="'.$mode.'" selected'),'Form selection');
 // A later global rename must not change the persisted offer output or copied values.
 $changed=$values;$changed[$mode]=Custom::definition($mode,['label'=>'Neu','unit'=>'je neue Einheit']);
 $serviceOptionsPdo->prepare('UPDATE offer_settings SET setting_value=?')->execute([json_encode($changed)]);
 customAssert(Renderer::priceLabel(Options::normalizeItem($row))===$price,'Historical snapshot changed');
 $serviceOptionsPdo->prepare('UPDATE offer_settings SET setting_value=?')->execute([json_encode($values)]);
 foreach (['','0'] as $amount) {
  $zero=$row;$zero['price_value']=$amount;
  customAssert(str_starts_with(Renderer::priceLabel($zero),$amount===''?'kein Aufpreis':($mode===$eur?'€ 0,00':'0,00 %')),'Empty/zero price');
 }
}
foreach ([['label'=>'','unit'=>'x'],['label'=>'x','unit'=>'<script>'],['label'=>'x','unit'=>'{betrag}'],['label'=>['x'],'unit'=>'x'],['label'=>'x','unit'=>str_repeat('x',181)]] as $bad) {
 try{Custom::definition($eur,$bad);throw new RuntimeException('Bad custom definition accepted');}catch(DomainException){}
}
try{Options::normalizeItem(['price_mode'=>$eur,'price_value'=>'5']);throw new RuntimeException('Missing snapshot silently changes unit');}catch(DomainException){}
$defaults=Texts::defaults();customAssert(Texts::snapshot($defaults)===$defaults,'Historical defaults changed');
customAssert(!Options::priceModeAllowed('custom_eur_'.str_repeat('c',24),$values),'Unknown key allowed');
$oldHtml=Renderer::rowHtml(['title'=>'Alt','price_mode'=>'absolute','price_texts'=>$defaults],0,'service',true);
customAssert(str_contains($oldHtml,$eur),'Existing offer cannot choose new parameter');
echo "custom parameters: catalog, offer roundtrip, historical snapshots, copy, forms, PDF inputs, empty/zero and validation passed\n";
