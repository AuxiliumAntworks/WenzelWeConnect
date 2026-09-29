<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

function legacyPdfAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$design=App\Tenancy\TenantDesignCatalog::defaults();
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>$design],
    'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
    'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetischer Kunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
    'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],'destination_countries'=>['AT'=>'Österreich'],
    'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'ALT-007','title'=>'Altpositionsprüfung','offer_date'=>'2026-09-28','currency'=>'EUR'],
        'offer_block_instances'=>[
            ['id'=>1,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Logistik','sort_order'=>1,'is_enabled'=>1],
            ['id'=>2,'offer_id'=>7,'block_code'=>'freight.matrix','title'=>'Frachtkosten','structure_parent_id'=>1,'sort_order'=>2,'is_enabled'=>1,'data_json'=>'{}'],
        ],
        'offer_freight_matrices'=>[['id'=>5,'offer_id'=>7,'block_instance_id'=>2,'name'=>'Gespeicherte Matrix','price_basis'=>'PAL','load_unit_code'=>'EUP','currency'=>'EUR']],
        'offer_freight_matrix_rows'=>[['id'=>6,'offer_matrix_id'=>5,'row_label'=>'1 EUP','sort_order'=>1]],
        'offer_freight_matrix_cells'=>[['id'=>7,'offer_matrix_id'=>5,'offer_matrix_row_id'=>6,'source_offer_line_id'=>51,'zone_no'=>1,'zone_label'=>'Nord','price'=>'123.45','currency'=>'EUR']],
        'offer_freight_tariff_lines'=>[['id'=>51,'offer_id'=>7,'block_instance_id'=>2,'pallet_count'=>1,'quantity'=>'1.000','route_label'=>'NICHT-DOPPELT-AUSGEBEN','from_text'=>'1 EUP','to_text'=>'Nord','net_price'=>'123.45','net_total'=>'123.45','sort_order'=>1]],
        'offer_freight_price_adjustments'=>[['id'=>91,'offer_id'=>7,'block_instance_id'=>2,'offer_matrix_id'=>5,'adjustment_type'=>'zone_percent','percent_value'=>'5.0000','amount_value'=>null,'zone_numbers'=>'[1]','note'=>'INTERNE-ÄNDERUNG-NICHT-DRUCKEN']],
        'offer_sections'=>[['id'=>10,'offer_id'=>7,'title'=>'Zusatzleistungen','description'=>'Gespeicherter Abschnitt','sort_order'=>10]],
        'offer_items'=>[
            ['id'=>11,'offer_id'=>7,'section_id'=>10,'item_type'=>'position','title'=>'Sonderverpackung','description'=>'Nach Kundenwunsch','quantity'=>'2.000','unit'=>'Stk.','unit_price'=>'12.50','discount_percent'=>'0','net_total'=>'25.00','sort_order'=>10,'is_optional'=>0,'calculation_json'=>'{"source":"saved"}'],
            ['id'=>12,'offer_id'=>7,'section_id'=>null,'item_type'=>'optional','title'=>'Expressbearbeitung','description'=>'Nur auf Wunsch','quantity'=>'1.000','unit'=>'Pauschal','unit_price'=>'40.00','discount_percent'=>'0','net_total'=>'40.00','sort_order'=>20,'is_optional'=>1],
        ],
        'offer_locations'=>[['id'=>21,'offer_id'=>7,'location_role'=>'pickup','name'=>'Zentrallager','street'=>'Musterstraße 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT','contact_name'=>'Max Test','time_window'=>'08:00–12:00','sort_order'=>10]],
    ]];

$countryDb=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$countryDb->exec("CREATE TABLE freight_countries(country_code TEXT,name TEXT);INSERT INTO freight_countries VALUES('AT','Österreich'),('DE','Deutschland')");
$countryDb->beginTransaction();
$captured=(new App\Tenancy\TenantOfferPdfCountries($countryDb))->capture(['blocks'=>[]],$stand['content']);
$countryDb->commit();
legacyPdfAssert($captured===['AT'=>'Österreich'],'Country capture ignored offer locations');

$guard=new class extends PDO {public int $calls=0;public function __construct(){}
    public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}
    public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
$composer=new App\Tenancy\TenantOfferPdfDocument();$html=$composer->compose($stand)['body_html'];
foreach(['Gespeicherte Matrix','123,45','Angebotspositionen','Zusatzleistungen','Sonderverpackung','25,00 EUR','Expressbearbeitung','Abhol- und Lieferorte','Zentrallager','Österreich','Max Test','08:00–12:00'] as $needle)legacyPdfAssert(str_contains($html,$needle),'Legacy PDF content missing: '.$needle);
foreach(['NICHT-DOPPELT-AUSGEBEN','INTERNE-ÄNDERUNG-NICHT-DRUCKEN'] as $needle)legacyPdfAssert(!str_contains($html,$needle),'Matrix provenance printed twice: '.$needle);
legacyPdfAssert(substr_count($html,'123,45')===1,'Saved matrix price was duplicated');

$sign=static function(array $value):array{unset($value['sha256']);$value['sha256']=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));return $value;};
$pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-legacy-mpdf'))->render($sign($stand));
legacyPdfAssert(str_starts_with($pdf,'%PDF-'),'Legacy content produced no PDF');
legacyPdfAssert($guard->calls===0,'Legacy PDF rendering performed live reads');

foreach(['unrepresented','foreign_item','missing_country','duplicate_item','bad_number','orphan_source','bad_adjustment'] as $case){
    $bad=$stand;
    if($case==='unrepresented')$bad['content']['offer_freight_tariff_lines'][]=['id'=>52,'offer_id'=>7,'quantity'=>1,'net_price'=>50,'net_total'=>50];
    if($case==='foreign_item')$bad['content']['offer_items'][0]['offer_id']=8;
    if($case==='missing_country')$bad['destination_countries']=[];
    if($case==='duplicate_item')$bad['content']['offer_items'][]=$bad['content']['offer_items'][0];
    if($case==='bad_number')$bad['content']['offer_items'][0]['net_total']='NaN';
    if($case==='orphan_source')$bad['content']['offer_freight_matrix_cells'][0]['source_offer_line_id']=999;
    if($case==='bad_adjustment')$bad['content']['offer_freight_price_adjustments'][0]['offer_matrix_id']=999;
    try{$composer->compose($bad);throw new RuntimeException('Invalid legacy content accepted: '.$case);}catch(DomainException){}
}
legacyPdfAssert($guard->calls===0,'Invalid legacy content caused live reads');
$disabled=$stand;
$disabled['content']['offer_block_instances'][]=['id'=>3,'offer_id'=>7,'block_code'=>'freight.matrix','title'=>'Deaktivierte Altmatrix','sort_order'=>3,'is_enabled'=>0,'data_json'=>'{}'];
$disabled['content']['offer_freight_tariff_lines'][]=['id'=>52,'offer_id'=>7,'block_instance_id'=>3,'quantity'=>1,'net_price'=>50,'net_total'=>50];
legacyPdfAssert(str_contains($composer->compose($disabled)['body_html'],'Gespeicherte Matrix'),'Disabled historical freight line blocked the active PDF');
if($path=getenv('TENANT_LEGACY_CONTENT_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured offer legacy content: items, sections, locations, matrix provenance, rejection paths and zero live reads passed.\n";
