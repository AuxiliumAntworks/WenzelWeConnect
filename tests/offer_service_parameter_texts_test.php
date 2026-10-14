<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferServiceParameterTexts as Texts;
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;
$assert = static function(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);};
$assert(App\Admin\SettingsNavigation::backButton('/system/settings/service-parameters') === '', 'Duplicate settings back action');
$defaults=Texts::defaults();
$serviceOptionsPdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INT)');
$custom=$defaults;
$custom['absolute']=['label'=>'Pro Sendung','text'=>'€ {betrag} pro Sendung'];
$custom['per_aviso']=['label'=>'Avisierung','text'=>'€ {betrag} für das Aviso'];
$custom['percent_freight_surcharge']=['label'=>'Frachtzuschlag','text'=>'{betrag} % Frachtzuschlag'];
$custom['on_request']=['label'=>'Individuelle Anfrage','text'=>'Preis nach Vereinbarung'];
$preSms = $custom; unset($preSms['per_sms']);
$upgraded = Texts::snapshot($preSms);
$assert(array_diff_key($upgraded, ['per_sms'=>true]) === $preSms, 'Historical texts changed');
$assert($upgraded['per_sms'] === $defaults['per_sms'], 'SMS default absent from old snapshot');
$bad = $preSms; unset($bad['per_aviso']);
try { Texts::validate($bad); throw new RuntimeException('Incomplete historical set accepted'); } catch (DomainException) {}
$insert=$serviceOptionsPdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)');$insert->execute([Texts::KEY,json_encode($preSms)]);
$assert(Options::priceModes()['per_aviso']==='Avisierung','Configured selection missing');
$assert(Options::priceModeAllowed('per_aviso')&&!Options::priceModeAllowed('fake'),'Stable mode keys');
$old=Options::normalizeItem(['title'=>'Alt','price_mode'=>'per_aviso','price_value'=>'1.20']);
$assert(Renderer::priceLabel($old)==='€ 1,20 je Aviso','Old offer reinterpreted');
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$legacy=Options::outputItems($block,[]);
$assert(Renderer::priceLabel($legacy[0])==='€ 8,50 je Lieferung','Historical central-live offer changed');
$newBlock=$block+['data_json'=>json_encode(['service_parameter_texts'=>$custom])];
$assert(Renderer::priceLabel(Options::outputItems($newBlock,[])[0])==='€ 8,50 pro Sendung','New central-live block misses captured text');
$snapshot=Options::additionalServicesSnapshotForBlock($block);
$assert(Renderer::priceLabel($snapshot[0])==='€ 8,50 pro Sendung','New takeover misses current text');
$post=['service_title'=>['Neue Leistung'],'service_price_mode'=>['percent_freight_surcharge'],'service_price_value'=>['8.50'],'service_minimum_value'=>['25'],'service_price_texts'=>[json_encode($custom)],'service_category_codes_text'=>['ltl'],'service_countries_text'=>['AT']];
$saved=Options::optionsFromPost($post);logisticsTestData(10,['service_options_source'=>'offer_snapshot','service_options'=>$saved]);
$reloaded=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true);
$items=Options::outputItems($block,$reloaded);
$expected='8,50 % Frachtzuschlag, mind. € 25,00';
$assert(Renderer::priceLabel($items[0])===$expected,'Round trip loses wording');
$serviceOptionsPdo->exec('DELETE FROM offer_settings');
$assert(Renderer::priceLabel($items[0])===$expected,'Settings changes rewrite snapshots');
$assert(Renderer::priceLabel(Options::normalizeItem($items[0]))===$expected,'Copy normalization loses snapshot');
$openOld=Options::optionsFromPost(array_diff_key($post,['service_price_texts'=>true]));
$assert(Renderer::priceLabel($openOld[0])==='8,50 % Aufschlag auf die Frachtkosten, mind. € 25,00','Open pre-deploy form loses legacy text');
foreach([Renderer::pdfHtml($block,$items),Renderer::plain($block,$items)] as $html){
 $text=preg_replace('/\s+/u',' ',strip_tags(str_replace('</div>',' </div>',$html)));
 $assert(str_contains($text,$expected),'PDF/text mismatch');
}
foreach($defaults as $mode=>$row){
 foreach(['','0','8.50'] as $amount){
  $item=['price_mode'=>$mode,'price_value'=>$amount,'minimum_value'=>'25'];
  $assert(Renderer::priceLabel($item)===Renderer::priceLabel(Texts::capture($item,$defaults)),'Default mismatch '.$mode);
 }
}
$assert(Renderer::priceLabel(Texts::capture(['price_mode'=>'on_request'],$custom))==='Preis nach Vereinbarung','Request wording');
foreach(['',str_repeat('x',241),'<img src=x>','{unbekannt}','{betrag} {betrag}'] as $invalid){
 $bad=$custom;$bad['absolute']['text']=$invalid;
 try{Texts::validate($bad);throw new RuntimeException('Invalid accepted');}catch(DomainException){}
}
$malicious=$custom;$malicious['absolute']['label']='Sendung " &';
$html=Renderer::rowHtml(Texts::capture(['title'=>'Test','price_mode'=>'absolute','price_value'=>'25'],$malicious),0,'service',true,[]);
$assert(str_contains($html,'&quot;')&&str_contains($html,'service_price_texts[0]'),'Hidden snapshot escaping');
$stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],'destination_countries'=>['AT'=>'Österreich']];
$adapter=new App\Tenancy\TenantOfferPdfServices();
$assert(str_contains(strip_tags($adapter->render($stand,$block,$adapter->items($block,$reloaded))),'Frachtzuschlag'),'Tenant PDF loses text');
if ($dir = getenv('SERVICE_PARAMETER_PDF_DIR')) {
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $visual=$items;
    $long=$custom;$long['per_aviso']['text']='€ {betrag} für die telefonische Avisierung einschließlich einer ausführlichen Abstimmung des Zustelltermins';
    $visual[]=Texts::capture(['title'=>'Telefonische Avisierung mit längerer Tarifbeschreibung','price_mode'=>'per_aviso','price_value'=>'12.50','countries'=>['AT']],$long);
    $visual[]=$old+['countries'=>['AT']];
    foreach (['legacy'=>Renderer::pdfHtml($block,$visual,['AT'=>'Österreich']),'tenant'=>$adapter->render($stand,$block,$adapter->items($block,['service_options_source'=>'offer_snapshot','service_options'=>$visual]))] as $name=>$body) {
        $pdf=new Mpdf\Mpdf(['tempDir'=>$dir.'/mpdf','format'=>'A4']);
        $pdf->WriteHTML('<style>.pdf-table-numeric{text-align:right}body{font-family:dejavusans}</style>'.$body);
        $pdf->Output($dir.'/'.$name.'.pdf',Mpdf\Output\Destination::FILE);
    }
}
echo "offer service parameter texts test passed\n";
