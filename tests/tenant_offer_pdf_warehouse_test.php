<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

function warehousePdfAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }

$catalog = [
    'tenant_id'=>1,'revision'=>4,
    'locations'=>[['name'=>'Graz','order_email'=>'catalog@example.invalid','order_email_name'=>'Lagerteam']],
    'services'=>['Einlagern'],
    'definitions'=>App\Services\OfferWarehouseCatalogService::moduleDefinitionsFromText(
        'custom | Mandantenmodul | Nur für den Test',
        'custom | per_crate | je Kiste'
    ),
    'storage_types'=>App\Services\OfferWarehouseCatalogService::storageTypeOptionsFromText('Kühlhaus | Gekühltes Lager'),
];

// The capture resolves only the requested tenant and produces a self-contained catalog.
$captureDb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$captureDb->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT);CREATE TABLE tenant_warehouse_catalogs(tenant_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER)');
$values = json_encode(['locations_json'=>'[{"name":"Graz","order_email":"catalog@example.invalid","order_email_name":"Lagerteam"}]','services_json'=>'["Einlagern"]','module_types_text'=>'custom | Mandantenmodul | Nur für den Test','unit_options_text'=>'custom | per_crate | je Kiste','storage_types_text'=>'Kühlhaus | Gekühltes Lager'], JSON_THROW_ON_ERROR);
$statement = $captureDb->prepare('INSERT INTO app_tenants VALUES(?,?);');
$statement->execute([1,'wenzel']);$statement->execute([2,'other']);
$statement = $captureDb->prepare('INSERT INTO tenant_warehouse_catalogs VALUES(?,?,?)');
$statement->execute([1,$values,4]);
$statement->execute([2,json_encode(['locations_json'=>'[]','services_json'=>'[]','module_types_text'=>'foreign | Fremd','unit_options_text'=>'foreign | flat | fremd','storage_types_text'=>''],JSON_THROW_ON_ERROR),9]);
$captureDb->beginTransaction();
$captured = (new App\Tenancy\TenantOfferPdfWarehouseCatalog($captureDb))->capture(1,['blocks'=>[['block_code'=>'warehouse.logistics']]]);
$captureDb->commit();
warehousePdfAssert($captured === $catalog, 'Mandantenkatalog wurde nicht vollständig oder nicht isoliert erfasst.');

$data = ['editor'=>'warehouse_logistics','warehouse'=>[
    'warehouse_location'=>'Graz','warehouse_order_email'=>'saved@example.invalid','warehouse_available_from'=>'2026-10-01','warehouse_notes'=>'Trocken & sicher',
    'warehouse_modules'=>[
        ['type'=>'custom','title'=>'','unit'=>'per_crate','price_value'=>'12,50','quantity'=>'4','storage_type'=>'Kühlhaus','description'=>'Synthetische Ware'],
        ['type'=>'custom','title'=>'Unsichtbar','unit'=>'per_crate','price_value'=>'999','is_active'=>false],
    ],
],'post_content'=>'Lagerlogistik-Ausleittext.'];
$parent=['id'=>39,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Logistik-Leistungen','content'=>'','data_json'=>'{}','sort_order'=>1];
$block=['id'=>40,'offer_id'=>7,'block_code'=>'warehouse.logistics','title'=>'Lagerlogistik','content'=>'','data_json'=>json_encode($data,JSON_THROW_ON_ERROR),'structure_parent_id'=>39,'sort_order'=>2];
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],
    'structure_rules'=>App\Services\OfferStructureService::defaultRules(),'warehouse_catalog'=>$catalog,
    'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetischer Kunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
    'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
    'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'TEST-WH-007','title'=>'Synthetisches Lager-Angebot','offer_date'=>'2026-09-28','valid_until'=>'2026-12-31'],
        'offer_block_instances'=>[$parent,$block],'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[]],
];

$guard = new class extends PDO { public int $calls=0; public function __construct(){}
    public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}
    public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');} };
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);

$composer = new App\Tenancy\TenantOfferPdfDocument();
$composed = $composer->compose($stand);
foreach (['Lagerlogistik','saved@example.invalid','01.10.2026','Mandantenmodul','je Kiste','EUR 12,50','Gekühltes Lager','Synthetische Ware','Lagerlogistik-Ausleittext.'] as $text) {
    warehousePdfAssert(str_contains($composed['body_html'],$text), 'Lagerlogistik-PDF-Inhalt fehlt: '.$text);
}
warehousePdfAssert(!str_contains($composed['body_html'],'catalog@example.invalid') && !str_contains($composed['body_html'],'Unsichtbar') && !str_contains($composed['body_html'],'999'), 'Gespeicherte Werte oder Inaktivfilter wurden nicht eingehalten.');
$sign=static function(array $value):array{unset($value['sha256']);$value['sha256']=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));return $value;};
$pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-tenant-warehouse-mpdf'))->render($sign($stand));
warehousePdfAssert(str_starts_with($pdf,'%PDF-'),'Lagerlogistik-Dokument erzeugte keine PDF-Bytes.');
warehousePdfAssert($guard->calls===0,'Lagerlogistik-Dokument führte Live-Datenbankabfragen aus.');

$defaultBlock=$block;$defaultBlock['data_json']='{"editor":"warehouse_logistics"}';$defaultBlock['library_default_data_json']=json_encode($data,JSON_THROW_ON_ERROR);
$defaultStand=$stand;$defaultStand['content']['offer_block_instances'][1]=$defaultBlock;
warehousePdfAssert(str_contains($composer->compose($defaultStand)['body_html'],'Synthetische Ware'),'Erfasste Lagerlogistik-Vorlage wurde nicht verwendet.');
$missing=$stand;unset($missing['warehouse_catalog']);
try{$composer->compose($missing);throw new RuntimeException('Fehlender Lagerlogistik-Katalogstand wurde akzeptiert.');}catch(DomainException){}
$foreign=$stand;$foreign['warehouse_catalog']['tenant_id']=2;
try{$composer->compose($foreign);throw new RuntimeException('Fremder Lagerlogistik-Katalogstand wurde akzeptiert.');}catch(DomainException){}
$invalid=$stand;$invalidData=$data;$invalidData['warehouse']['warehouse_modules']='invalid';$invalid['content']['offer_block_instances'][1]['data_json']=json_encode($invalidData,JSON_THROW_ON_ERROR);
try{$composer->compose($invalid);throw new RuntimeException('Ungültige Lagerlogistikmodule wurden akzeptiert.');}catch(DomainException){}
$tooMany=$stand;$tooManyData=$data;$tooManyData['warehouse']['warehouse_modules']=array_fill(0,201,$data['warehouse']['warehouse_modules'][0]);$tooMany['content']['offer_block_instances'][1]['data_json']=json_encode($tooManyData,JSON_THROW_ON_ERROR);
try{$composer->compose($tooMany);throw new RuntimeException('Zu viele Lagerlogistikmodule wurden akzeptiert.');}catch(DomainException){}

if($path=getenv('TENANT_WAREHOUSE_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured tenant Lagerlogistik PDF: isolated catalog, modules, locations, limits and zero live reads passed.\n";
