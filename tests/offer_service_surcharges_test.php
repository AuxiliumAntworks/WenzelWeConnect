<?php
declare(strict_types=1);
define('SERVICE_SEARCH_TEST_NO_RENDER', true);
require __DIR__.'/support/offer_service_search_page.php';

use App\Services\OfferServiceCatalogService as Catalog;
use App\Services\OfferServiceOptionsService as Options;
use App\Services\OfferServicesSettingsService as Settings;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$assert = static function(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$block = ['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$legacy = Options::additionalServicesSnapshotForBlock($block);
$_SERVER['REQUEST_METHOD'] = 'POST'; $_GET = [];
$_POST = ['_csrf'=>'synthetic','custom_parameters_present'=>'1','id'=>3,'title'=>'Zuschlag <Sondertransport>',
    'service_type'=>'surcharge','category_codes'=>['piece_goods','ltl'],'countries'=>['AT'],
    'price_mode'=>'percent_freight','price_value'=>'8,50','minimum_value'=>'25','is_active'=>'1','piece_goods_scope'=>'parcel'];
try { (new Settings())->handle('/system/settings/services'); throw new RuntimeException('Missing redirect'); }
catch (LogicException $redirect) { $assert(str_contains($redirect->getMessage(),'saved=1'), 'Surcharge save rejected'); }
$stored = $serviceOptionsPdo->query('SELECT * FROM offer_service_options WHERE id=3')->fetch(PDO::FETCH_ASSOC);
$assert($stored['service_type']==='surcharge' && $stored['piece_goods_scope']==='parcel', 'Stored type/scope lost');
$assert(Catalog::typeOptions()['surcharge']==='Zuschläge', 'Type missing');
$_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = ['type_category'=>'surcharge','edit'=>3];
$before = $serviceOptionsPdo->catalogReads;
ob_start(); (new Settings())->handle('/system/settings/services'); $html = ob_get_clean();
$assert($serviceOptionsPdo->catalogReads-$before===1, 'Extra catalog query');
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$html); $xpath = new DOMXPath($dom);
$assert($xpath->query('//select[@name="service_type"]/option[@value="surcharge" and @selected]')->length===1, 'Editing loses type');
$assert($xpath->query('//select[@name="type_category"]/option[@value="surcharge" and @selected]')->length===1, 'Type filter lost');
$assert($xpath->query('//table//div[@class="w-services-title"]')->length===1, 'Filter mixes types');
$snapshot = Options::additionalServicesSnapshotForBlock($block);
$assert(count($snapshot)===1 && $snapshot[0]['service_type']==='surcharge', 'Takeover drops surcharge');
$assert(Options::filterServicesByType(Catalog::centralServices(), 'transit_time')[0]['id']===1, 'Transit selection changed');
$assert(!App\Services\OfferServicePieceGoodsScope::matches($stored,['standard']), 'Parcel surcharge leaked into standard freight');
$assert(App\Services\OfferServicePieceGoodsScope::matches($stored,['parcel']), 'Parcel surcharge missing');

// Submit the actual rendered row fields, including hidden metadata, then store/reload JSON.
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.Renderer::rowHtml($snapshot[0],0,'service',true));
$xpath = new DOMXPath($dom); $pairs = [];
foreach ($xpath->query('//input[@name]|//select[@name]|//textarea[@name]') as $field) {
    $value = $field->tagName==='textarea' ? $field->textContent : $field->getAttribute('value');
    if ($field->tagName==='select') $value = $xpath->query('option[@selected]', $field)->item(0)?->getAttribute('value') ?? '';
    $pairs[] = urlencode($field->getAttribute('name')).'='.urlencode($value);
}
parse_str(implode('&',$pairs),$post);
$roundtrip = Options::optionsFromPost($post);
$data = ['service_options_source'=>'offer_snapshot','service_options'=>$roundtrip,'additional_transit_options'=>[]];
$serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10')->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
$data = json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
$assert($data['service_options'][0]['service_type']==='surcharge', 'Edit/save loses classification');
$assert($data['service_options'][0]['price_value']==='8.50' && $data['service_options'][0]['minimum_value']==='25.00', 'Tariff changed');
$serviceOptionsPdo->exec("UPDATE offer_service_options SET service_type='additional_service',title='Changed catalog' WHERE id=3");
$output = Options::outputItems($block,$data);
$assert($output[0]['service_type']==='surcharge' && $output[0]['title']===$snapshot[0]['title'], 'Live catalog reinterprets copy');
$assert(!in_array('surcharge',array_column($legacy,'service_type'),true), 'Old copy reclassified');
$historical = Options::normalizeItem(['title'=>'Historischer Zuschlag','price_value'=>'4']);
$assert(!isset($historical['service_type']), 'Historical title inferred as surcharge');

$items = [$output[0],$historical,['title'=>'Express','description'=>'','source_service_id'=>7,'price_value'=>'10','countries'=>[]]];
$pdf = Renderer::pdfHtml($block,$items,['AT'=>'Österreich']);
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$pdf); $xpath = new DOMXPath($dom);
$assert($xpath->query('//table[contains(@class,"service-options-compact")]')->length===3,'Missing separate table');
$assert($xpath->query('//h4[text()="Zuschläge"]/following-sibling::table[1]//div[text()="Zuschlag <Sondertransport>"]')->length===1,'Wrong surcharge grouping or escaping');
$assert($xpath->query('//h4[text()="Zuschläge"]/following-sibling::table[1]//th[@class="pdf-table-numeric"]')->length===1,'Price heading alignment missing');
$assert(strpos($pdf,'Historischer Zuschlag')<strpos($pdf,'<h4>Zuschläge</h4>'),'Historical copy moved');
$assert(str_contains(Renderer::plain($block,$items,['AT'=>'Österreich']),"Zuschläge\n\nZuschlag"),'Fallback missing section');
$assert(!str_contains(Renderer::pdfHtml($block,[$historical]),'<h4>Zuschläge</h4>'),'Empty surcharge section');
$tenant = new App\Tenancy\TenantOfferPdfServices();
$tenantItems = $tenant->items($block,$data);
$assert($tenantItems[0]['service_type']==='surcharge','Captured tenant output loses type');
$stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],'destination_countries'=>['AT'=>'Österreich']];
$assert(str_contains($tenant->render($stand,$block,$tenantItems),'<h4>Zuschläge</h4>'),'Tenant table missing');
try { $tenant->items($block,array_replace($data,['service_options'=>[array_replace($output[0],['service_type'=>['surcharge']])]])); throw new RuntimeException('Invalid type accepted'); }
catch (DomainException) {}
echo "Surcharges: settings save/filter/reload, scope, takeover, row/JSON roundtrip, historical preservation, HTML/native grouping, tenant validation and one catalog read passed (auth boundary stubbed).\n";
