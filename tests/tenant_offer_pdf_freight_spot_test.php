<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

function freightSpotDocumentAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$data=[
    'editor'=>'freight_spot',
    'spot_service_date_from'=>'2026-10-01',
    'spot_service_date_to'=>'2026-10-31',
    'spot_transit_time'=>'2 Werktage',
    'spot_show_ftl_unit_prices_pdf'=>true,
    'spot_show_ftl_total_price_pdf'=>true,
    'spot_pdf_price_settings_v2'=>true,
    'spot_pdf_total_settings_v1'=>true,
    'spot_rows'=>[[
        'spot_type'=>'ftl','relation_uid'=>'synthetic-ftl','quantity'=>'2','loading_unit_label'=>'Planentrailer',
        'loading_type'=>'rear','price'=>'300','description'=>'Nur synthetische Testfracht.',
        'sender_stops'=>[['country'=>'AT','zip'=>'8402','city'=>'Werndorf','name'=>'Synthetischer Absender']],
        'recipient_stops'=>[['country'=>'DE','zip'=>'80331','city'=>'München','name'=>'Synthetischer Empfänger']],
        'adr'=>'0','b2c'=>'0','aviso'=>'1','tail_lift'=>'0','pallet_exchange'=>'0',
    ]],
    'spot_tours'=>[[
        'title'=>'Synthetische Verteiltour','start_location'=>'Testdepot Graz','end_location'=>'Testdepot Graz',
        'rate'=>'80.00','unit'=>'hour','start_at'=>'2026-10-02T08:00','end_at'=>'2026-10-02T10:00','description'=>'',
        'adr'=>'0','b2c'=>'0','aviso'=>'1','pallet_exchange'=>'0','tail_lift'=>'1',
        'loading'=>[['kind'=>'address','country'=>'AT','name'=>'Testlager','street'=>'Teststraße 1','zip'=>'8010','city'=>'Graz']],
        'unloading'=>[['kind'=>'area','country'=>'DE','area'=>'Testgebiet München']],
    ]],
];
$parent=['id'=>19,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Logistik-Leistungen','content'=>'','data_json'=>'{}','sort_order'=>1];
$block=['id'=>20,'offer_id'=>7,'block_code'=>'freight.spot','title'=>'Frachtkosten FTL','content'=>'','data_json'=>json_encode($data,JSON_THROW_ON_ERROR),'structure_parent_id'=>19,'sort_order'=>2];
$design=App\Tenancy\TenantDesignCatalog::defaults();
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>$design],
    'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
    'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetischer Kunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
    'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
    'destination_countries'=>['AT'=>'Österreich','DE'=>'Deutschland'],
    'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'TEST-FTL-007','title'=>'Synthetisches FTL-Angebot','offer_date'=>'2026-09-28','valid_until'=>'2026-10-31'],
        'offer_block_instances'=>[$parent,$block],
        'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[],
    ],
];

$countryDb=new PDO('sqlite::memory:');
$countryDb->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$countryDb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$countryDb->exec("CREATE TABLE freight_countries(country_code TEXT PRIMARY KEY,name TEXT);INSERT INTO freight_countries VALUES('AT','Österreich'),('DE','Deutschland'),('FR','Nicht verwendet')");
$countryDb->beginTransaction();
$captured=(new App\Tenancy\TenantOfferPdfCountries($countryDb))->capture(['blocks'=>[$block]]);
$countryDb->commit();
freightSpotDocumentAssert($captured===['AT'=>'Österreich','DE'=>'Deutschland'],'Spot-Länder wurden nicht vollständig und minimal erfasst.');
// 27.11.2026 (Wenzel-Umschaltung): Altwerte wie „Ö“ oder „A“ werden wie im bisherigen Weg nicht nachgeschlagen statt abzubrechen.
$legacyCountryData=json_decode($block['data_json'],true);$legacyCountryData['spot_rows'][0]['sender_stops'][0]['country']='Ö';$legacyCountryData['spot_rows'][0]['recipient_stops'][0]['country']='A';
$legacyCountryBlock=$block;$legacyCountryBlock['data_json']=json_encode($legacyCountryData);
$countryDb->beginTransaction();
$legacyCaptured=(new App\Tenancy\TenantOfferPdfCountries($countryDb))->capture(['blocks'=>[$legacyCountryBlock]]);
$countryDb->commit();
freightSpotDocumentAssert(!isset($legacyCaptured['Ö'])&&!isset($legacyCaptured['A']),'Ungültige Spot-Altländer wurden nachgeschlagen.');
$countryDb->exec("UPDATE freight_countries SET name='Später geändert'");
freightSpotDocumentAssert($captured['AT']==='Österreich','Erfasster Ländername änderte sich nachträglich.');

$guard=new class extends PDO {public int $calls=0;public function __construct(){}
    public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}
    public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);

$composer=new App\Tenancy\TenantOfferPdfDocument();
$composed=$composer->compose($stand);
foreach(['Frachtkosten FTL','Leistungszeitraum','Fracht Komplettladung','Österreich 8402 Werndorf','Deutschland 80331 München','Planentrailer','600,00 EUR','Synthetische Verteiltour','160,00 EUR'] as $text){
    freightSpotDocumentAssert(str_contains($composed['body_html'],$text),'Spot-PDF-Inhalt fehlt: '.$text);
}
$sign=static function(array $value):array{unset($value['sha256']);$value['sha256']=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));return $value;};
$pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-tenant-spot-mpdf'))->render($sign($stand));
freightSpotDocumentAssert(str_starts_with($pdf,'%PDF-'),'Spot-Dokument erzeugte keine PDF-Bytes.');
freightSpotDocumentAssert($guard->calls===0,'Spot-Dokument führte Live-Datenbankabfragen aus.');

$missingCountry=$stand;unset($missingCountry['destination_countries']['DE']);
try{$composer->compose($missingCountry);throw new RuntimeException('Fehlender erfasster Spot-Ländername wurde akzeptiert.');}catch(DomainException){}
$invalid=$stand;$invalid['content']['offer_block_instances'][1]['data_json']=json_encode(['editor'=>'freight_spot','spot_rows'=>'invalid'],JSON_THROW_ON_ERROR);
try{$composer->compose($invalid);throw new RuntimeException('Ungültige Spot-Positionsstruktur wurde akzeptiert.');}catch(DomainException){}
$tooMany=$stand;$tooManyData=$data;$tooManyData['spot_rows']=array_fill(0,501,$data['spot_rows'][0]);$tooMany['content']['offer_block_instances'][1]['data_json']=json_encode($tooManyData,JSON_THROW_ON_ERROR);
try{$composer->compose($tooMany);throw new RuntimeException('Zu viele Spot-Positionen wurden akzeptiert.');}catch(DomainException){}

if($path=getenv('TENANT_SPOT_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured tenant Spot PDF: FTL rows, tours, country snapshot, limits and zero live reads passed.\n";
