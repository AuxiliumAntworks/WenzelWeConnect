<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\FtlPriceListService as Ftl;
$guard=new class extends PDO {public function __construct(){} public function prepare(string $q,array $options=[]):PDOStatement|false{throw new LogicException('Live lookup');}public function query(string $q,?int $mode=null,mixed ...$args):PDOStatement|false{throw new LogicException('Live lookup');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
$list=Ftl::fromPost(['ftl_price_list_present'=>'1','ftl_loading_place'=>'Test-Lager','ftl_price_source'=>file_get_contents(__DIR__.'/support/ftl_price_list.txt')],[],['RS'=>'Serbien','SI'=>'Slowenien','DE'=>'Deutschland','HU'=>'Ungarn']);
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],
 'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
 'parties'=>['recipient'=>['id'=>9,'name'=>'Testkunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
 'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
 'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'FTL-TEST','title'=>'Testangebot','offer_date'=>'2026-10-08','valid_until'=>'2026-11-08'],
 'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[],
 'offer_block_instances'=>[
 ['id'=>1,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Logistik','sort_order'=>1],
 ['id'=>2,'offer_id'=>7,'block_code'=>'freight.ftl_price_list','title'=>'FTL-Preisliste','structure_parent_id'=>1,'sort_order'=>2,'data_json'=>json_encode(['ftl_price_list'=>$list])]
 ]]];
$html=(new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html'];
if(!str_contains($html,'Debrecen')||!str_contains($html,'1.898,00 EUR')||!str_contains($html,'Serbien'))throw new RuntimeException('Captured price list missing from full tenant PDF composition');
if(str_contains($html,'page-break-inside:avoid'))throw new RuntimeException('Grouped price list kept on one page');
$bad=$stand;$bad['content']['offer_block_instances'][1]['data_json']='{"ftl_price_list":{"rows":[{"country":"DE","country_name":"Deutschland","place":"Ort","price_cents":"not a number"}]}}';
try{(new App\Tenancy\TenantOfferPdfDocument())->compose($bad);throw new RuntimeException('Malformed snapshot rendered');}catch(DomainException){}
echo "PASS: full tenant PDF composition, grouped FTL list, snapshot-only rendering and malformed-row rejection.\n";
