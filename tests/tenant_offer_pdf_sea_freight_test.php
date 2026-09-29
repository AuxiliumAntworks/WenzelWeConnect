<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

function seaFreightDocumentAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$sea=[
    'valid_until'=>'2026-12-31','validity_basis'=>'shipment','show_incoterm_legend_pdf'=>true,
    'carrier_options'=>['SYNTHETIC LINE'],
    'incoterm_definitions'=>[
        ['code'=>'FCA','description'=>'Frei Frachtführer','origin_enabled'=>true,'destination_enabled'=>true,'sort_order'=>10],
        ['code'=>'DAP','description'=>'Geliefert benannter Ort','origin_enabled'=>true,'destination_enabled'=>true,'sort_order'=>20],
    ],
    'load_equipment_options'=>[['code'=>'SEA_40_HC','name'=>'40 ft High Cube','label'=>'40 ft HC','category_codes'=>['sea_freight']]],
    'extra_definitions'=>[['code'=>'bol','title'=>'Bill of Lading','mode'=>'flat','value'=>'75','unit'=>'EUR','basis'=>'none','preset'=>'export','sort_order'=>10]],
    'relations'=>[[
        'origin_incoterm'=>'FCA','origin_place'=>'Graz','destination_incoterm'=>'DAP','destination_place'=>'Hamburg',
        'quantity'=>'2','load_equipment_code'=>'SEA_40_HC','load_equipment_label'=>'40 ft HC','price'=>'2500','price_basis'=>'container','currency'=>'EUR',
        'handling'=>'loading_site','free_time_hours'=>'2','routing'=>'Graz – Hamburg','transit_days'=>'5','carrier'=>'SYNTHETIC LINE','notes'=>'Nur synthetische Testdaten.',
        'extras'=>['bol'=>['enabled'=>true,'value'=>'75']],
    ]],
    'block_costs'=>['extras'=>['bol'=>['enabled'=>false,'value'=>'75']],'other_costs'=>''],
];
$data=['editor'=>'sea_freight','sea_freight'=>$sea,'text_align'=>'left','post_content'=>'Seefracht-Ausleittext.'];
$parent=['id'=>29,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Logistik-Leistungen','content'=>'','data_json'=>'{}','sort_order'=>1];
$block=['id'=>30,'offer_id'=>7,'block_code'=>'sea.freight','title'=>'Seefracht','content'=>'','data_json'=>json_encode($data,JSON_THROW_ON_ERROR),'structure_parent_id'=>29,'sort_order'=>2];
$design=App\Tenancy\TenantDesignCatalog::defaults();$design['pdf_font_size_base']='11.5';
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>$design],
    'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
    'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetischer Kunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
    'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
    'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'TEST-SEA-007','title'=>'Synthetisches Seefracht-Angebot','offer_date'=>'2026-09-28','valid_until'=>'2026-12-31'],
        'offer_block_instances'=>[$parent,$block],
        'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[],
    ],
];

$guard=new class extends PDO {public int $calls=0;public function __construct(){}
    public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}
    public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);

$composer=new App\Tenancy\TenantOfferPdfDocument();$composed=$composer->compose($stand);
foreach(['Seefracht','FCA Graz','DAP Hamburg','2 × 40 ft HC','EUR 2.500,00','SYNTHETIC LINE','Bill of Lading','31.12.2026 (Verschiffungsdatum)','FCA – Frei Frachtführer','Seefracht-Ausleittext.','font-size:11.50pt'] as $text){
    seaFreightDocumentAssert(str_contains($composed['body_html'],$text),'Seefracht-PDF-Inhalt fehlt: '.$text);
}
$sign=static function(array $value):array{unset($value['sha256']);$value['sha256']=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));return $value;};
$pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-tenant-sea-mpdf'))->render($sign($stand));
seaFreightDocumentAssert(str_starts_with($pdf,'%PDF-'),'Seefracht-Dokument erzeugte keine PDF-Bytes.');
seaFreightDocumentAssert($guard->calls===0,'Seefracht-Dokument führte Live-Datenbankabfragen aus.');

$defaultBlock=$block;$defaultBlock['data_json']='{"editor":"sea_freight"}';$defaultBlock['library_default_data_json']=json_encode(['sea_freight'=>$sea],JSON_THROW_ON_ERROR);
$defaultStand=$stand;$defaultStand['content']['offer_block_instances'][1]=$defaultBlock;
seaFreightDocumentAssert(str_contains($composer->compose($defaultStand)['body_html'],'DAP Hamburg'),'Erfasste Seefracht-Vorlage wurde nicht verwendet.');
$invalid=$stand;$invalidData=$data;$invalidData['sea_freight']['relations']='invalid';$invalid['content']['offer_block_instances'][1]['data_json']=json_encode($invalidData,JSON_THROW_ON_ERROR);
try{$composer->compose($invalid);throw new RuntimeException('Ungültige Seefracht-Relationen wurden akzeptiert.');}catch(DomainException){}
$tooMany=$stand;$tooManyData=$data;$tooManyData['sea_freight']['relations']=array_fill(0,201,$sea['relations'][0]);$tooMany['content']['offer_block_instances'][1]['data_json']=json_encode($tooManyData,JSON_THROW_ON_ERROR);
try{$composer->compose($tooMany);throw new RuntimeException('Zu viele Seefracht-Relationen wurden akzeptiert.');}catch(DomainException){}

if($path=getenv('TENANT_SEA_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured tenant Seefracht PDF: relations, catalogs, costs, font snapshot, limits and zero live reads passed.\n";
