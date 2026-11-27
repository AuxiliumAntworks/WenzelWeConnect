<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

function intermodalPdfAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function intermodalDensePath(array $waypoints):array{
    $result=[];
    for($i=0;$i<count($waypoints)-1;$i++){
        [$aLat,$aLon]=$waypoints[$i];[$bLat,$bLon]=$waypoints[$i+1];
        $steps=max(2,(int)ceil(max(abs($bLat-$aLat),abs($bLon-$aLon))*50));
        for($step=0;$step<$steps;$step++){$t=$step/$steps;$result[]=[round($aLat+($bLat-$aLat)*$t,7),round($aLon+($bLon-$aLon)*$t,7)];}
    }
    $result[]=$waypoints[count($waypoints)-1];return $result;
}

$quickData=['editor'=>'intermodal_route','intermodal'=>[
    'entry_mode'=>'ftl_terminals','title'=>'Terminalrelationen','ftl_relations'=>[[
        'quantity'=>'2','trailer'=>'Megatrailer','loading_type'=>'side','loading_type_other'=>'','description'=>'Synthetische Intermodalrelation','price'=>'1250',
        'adr'=>'0','b2c'=>'0','aviso'=>'1','pallet_exchange'=>'0','from_terminal_id'=>'11','to_terminal_id'=>'12',
        'sender_stops'=>[['name'=>'Werk Graz','street'=>'Testweg 1','zip'=>'8010','city'=>'Graz','country'=>'AT']],
        'recipient_stops'=>[['name'=>'Werk Hamburg','street'=>'Prüfstraße 2','zip'=>'20095','city'=>'Hamburg','country'=>'DE']],
        'from_terminal'=>['terminal_id'=>11,'name'=>'Terminal Werndorf','street'=>'Terminalstraße 1','zip'=>'8402','city'=>'Werndorf','country'=>'AT'],
        'to_terminal'=>['terminal_id'=>12,'name'=>'Terminal Hamburg','street'=>'Hafenweg 1','zip'=>'20457','city'=>'Hamburg','country'=>'DE'],
    ],[
        'quantity'=>'3','load_equipment_code'=>'IM_SATTEL','load_equipment_label'=>'Sattelauflieger kranbar','loading_type'=>'crane','description'=>'','transit_time'=>'48 Stunden',
        'vice_versa'=>'1','adr'=>'1','adr_text'=>'UN 1203 Benzin','adr_surcharge'=>'10','adr_unit'=>'percent','adr_display'=>'surcharge','b2c'=>'0','aviso'=>'0','pallet_exchange'=>'0',
        'prices'=>[['fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.100,00'],['fixed_slot'=>'1','load_state'=>'empty','price'=>'900']],
        'fixed_slots'=>['mon'=>['export'=>'2','import'=>'1'],'tue'=>['export'=>'2','import'=>''],'wed'=>['export'=>'','import'=>''],'thu'=>['export'=>'1','import'=>'1'],'fri'=>['export'=>'2','import'=>'2']],
        'included_services'=>[['source_id'=>'1','quantity'=>'2','text'=>'Kranhub'],['source_id'=>'0','quantity'=>'','text'=>'Schienenfracht']],
        'load_securing'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Sicherung gemäß Angebot {offer.number}']]]],JSON_THROW_ON_ERROR),
        'special_notes'=>'',
        'from_terminal_id'=>'11','to_terminal_id'=>'12','sender_stops'=>[],'recipient_stops'=>[],
        'from_terminal'=>['terminal_id'=>11,'name'=>'Terminal Werndorf','street'=>'Terminalstraße 1','zip'=>'8402','city'=>'Werndorf','country'=>'AT'],
        'to_terminal'=>['terminal_id'=>12,'name'=>'Terminal Hamburg','street'=>'Hafenweg 1','zip'=>'20457','city'=>'Hamburg','country'=>'DE'],
    ]],
],'post_content'=>'Intermodal-Ausleittext.'];

$regularData=['editor'=>'intermodal_route','intermodal'=>[
    'title'=>'Intermodale Zustellung','description'=>'Gespeicherter Bahnverlauf','show_map_pdf'=>true,
    'stops'=>[
        'pickup'=>['name'=>'Ladestelle Graz','street'=>'Werkstraße 1','zip'=>'8010','city'=>'Graz','country'=>'AT','latitude'=>'47.0707','longitude'=>'15.4395'],
        'road_to_rail'=>['terminal_id'=>11,'name'=>'Terminal Werndorf','street'=>'Terminalstraße 1','zip'=>'8402','city'=>'Werndorf','country'=>'AT','latitude'=>'46.924','longitude'=>'15.48'],
        'rail_to_road'=>['terminal_id'=>12,'name'=>'Terminal Hamburg','street'=>'Hafenweg 1','zip'=>'20457','city'=>'Hamburg','country'=>'DE','latitude'=>'53.54','longitude'=>'9.99'],
        'delivery'=>['name'=>'Abladeort Hamburg','street'=>'Prüfstraße 2','zip'=>'20095','city'=>'Hamburg','country'=>'DE','latitude'=>'53.5511','longitude'=>'9.9937'],
    ],
    'rail_connection'=>[
        'id'=>7,'name'=>'Werndorf – Hamburg',
        'terminals'=>[
            ['terminal_id'=>11,'name'=>'Terminal Werndorf','city'=>'Werndorf','country'=>'AT','latitude'=>'46.924','longitude'=>'15.48'],
            ['terminal_id'=>12,'name'=>'Terminal Hamburg','city'=>'Hamburg','country'=>'DE','latitude'=>'53.54','longitude'=>'9.99'],
        ],
        'segments'=>[['id'=>70,'name'=>'Synthetischer Gleisabschnitt','status'=>'verified','coords'=>intermodalDensePath([[46.924,15.48],[49.5,15.2],[51.5,13.5],[53.54,9.99]])]],
    ],
]];

$parent=['id'=>49,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Logistik-Leistungen','content'=>'','data_json'=>'{}','sort_order'=>1];
$quick=['id'=>50,'offer_id'=>7,'block_code'=>'intermodal.delivery','title'=>'Intermodal FTL','content'=>'','data_json'=>json_encode($quickData,JSON_THROW_ON_ERROR),'structure_parent_id'=>49,'sort_order'=>2];
$regular=['id'=>51,'offer_id'=>7,'block_code'=>'intermodal.route','title'=>'Intermodal Route','content'=>'','data_json'=>json_encode($regularData,JSON_THROW_ON_ERROR),'structure_parent_id'=>49,'sort_order'=>3];
$design=App\Tenancy\TenantDesignCatalog::defaults();$design['color_primary']='#123456';$design['color_background_dark']='#222222';

$captureDb=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$captureDb->exec('CREATE TABLE freight_countries(country_code TEXT PRIMARY KEY,name TEXT);INSERT INTO freight_countries VALUES("AT","Österreich"),("DE","Deutschland")');
$structure=['blocks'=>[$parent,$quick,$regular]];
$captureDb->beginTransaction();
$countries=(new App\Tenancy\TenantOfferPdfCountries($captureDb))->capture($structure);
$presentation=(new App\Tenancy\TenantOfferPdfIntermodalPresentation(dirname(__DIR__)))->capture(1,$structure,['tenant_id'=>1,'values'=>$design]);
$captureDb->commit();
intermodalPdfAssert($countries===['AT'=>'Österreich','DE'=>'Deutschland'],'Intermodal-Ländernamen wurden nicht vollständig erfasst.');
intermodalPdfAssert(($presentation['tenant_id']??0)===1&&($presentation['theme']['primary']??'')==='#123456','Intermodal-Darstellung wurde nicht an Mandant und Design gebunden.');
foreach(['truck','train'] as $mode)intermodalPdfAssert(str_starts_with(base64_decode($presentation['icons'][$mode]['content_base64'],true),'<svg'),'Lokales Intermodal-Symbol wurde nicht erfasst: '.$mode);
$bentMap=App\Services\IntermodalMapService::pdfMapPngBinary($regularData['intermodal'],$countries);
$straight=$regularData['intermodal'];$straight['rail_connection']['segments'][0]['coords']=intermodalDensePath([[46.924,15.48],[53.54,9.99]]);
$straightMap=App\Services\IntermodalMapService::pdfMapPngBinary($straight,$countries);
intermodalPdfAssert(is_string($bentMap)&&is_string($straightMap)&&!hash_equals(hash('sha256',$bentMap),hash('sha256',$straightMap)),'Gespeicherter Gleisverlauf beeinflusst die Snapshot-Karte nicht.');

$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>$design],
    'structure_rules'=>App\Services\OfferStructureService::defaultRules(),'destination_countries'=>$countries,'intermodal_presentation'=>$presentation,
    'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetischer Kunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
    'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
    'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'TEST-IM-007','title'=>'Synthetisches Intermodal-Angebot','offer_date'=>'2026-09-28','valid_until'=>'2026-12-31'],
        'offer_block_instances'=>[$parent,$quick,$regular],'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[]],
];

$guard=new class extends PDO{public int $calls=0;public function __construct(){}
    public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}
    public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);

$composer=new App\Tenancy\TenantOfferPdfDocument();$composed=$composer->compose($stand);
if($debug=getenv('TENANT_INTERMODAL_TEST_HTML'))file_put_contents($debug,$composed['body_html']);
foreach(['Intermodal FTL','Werk Graz, Testweg 1, 8010 Graz, Österreich','Werk Hamburg, Prüfstraße 2, 20095 Hamburg, Deutschland','€ 1.250,00','Megatrailer','Intermodal-Ausleittext.','Intermodal Route','Gespeicherter Bahnverlauf','Werndorf – Hamburg',
    // Erweiterte Relation (Nutzerauftrag 05.11.2026)
    'Sattelauflieger kranbar','>ohne Fixplatz</td>','>load</td>','€ 1.100,00','zzgl. ADR-Zuschlag 10 %','€ 110,00','>mit Fixplatz</td>','>empty</td>','€ 900,00','€ 90,00',
    'Fixplätze je Werktag','2 × Kranhub · Schienenfracht','UN 1203 Benzin','48 Stunden','Sicherung gemäß Angebot TEST-IM-007'] as $text){
    $flat=trim(preg_replace('/\s+/u',' ',str_replace("\u{00A0}",' ',html_entity_decode(strip_tags($composed['body_html']),ENT_QUOTES|ENT_HTML5,'UTF-8'))));
    intermodalPdfAssert(str_contains($composed['body_html'],$text)||str_contains($flat,$text),'Intermodal-PDF-Inhalt fehlt: '.$text);
}
intermodalPdfAssert(preg_match('~>Export</td>~u',$composed['body_html'])===1 && preg_match('~>Import</td>~u',$composed['body_html'])===1 && !str_contains($composed['body_html'],'Export (') && !str_contains($composed['body_html'],'Import (') && !str_contains($composed['body_html'],'Terminal Hamburg → Terminal Werndorf'),'Fixplätze nur Export/Import ohne Strecke (Nutzerauftrag 25.11.2026)');
intermodalPdfAssert(!str_contains($composed['body_html'],'border-top:0.9mm'),'Keine dicke Linie über dem Relationskopf');
intermodalPdfAssert(preg_match('~>2 × Megatrailer</td><td[^>]*>ohne Fixplatz</td>~u',$composed['body_html'])===1 && preg_match_all('~>3 × Sattelauflieger kranbar</td><td[^>]*>(ohne|mit) Fixplatz</td>~u',$composed['body_html'])===2 && str_contains($composed['body_html'],'>Ladeeinheit</th>') && !str_contains($composed['body_html'],'>Lademittel</td>'),'Einheit mit Anzahl als Spalte „Ladeeinheit“ je Preiszeile (Nutzerentscheidung 10.11.2026)');
// Direkt: keine Terminalangaben im Relationskopf, vice versa als ⇄ mit Text zwischen Abholung und Zustellung (Nutzerauftrag 26.11.2026).
intermodalPdfAssert(preg_match('~&#8644;<br><span[^>]*>vice versa</span></td>~u',$composed['body_html'])===1 && !str_contains($composed['body_html'],'font-size:15pt;font-weight:bold;line-height:1;">&#8644;</span>'),'Direkt: vice versa zwischen Abholung und Zustellung, kein Terminalkopf');
// Relationskopf: „vice versa“ als Text nur bei vice versa, nur im PDF-Kopf (Nutzerentscheidung 05.11.2026).
intermodalPdfAssert(!str_contains($flat,'Terminal Werndorf ⇄ Terminal Hamburg vice versa'),'Direkt: kein Terminal-Relationskopf');
intermodalPdfAssert(!str_contains($flat,'Terminal Werndorf → Terminal Hamburg vice versa'),'Kein „vice versa“ ohne vice versa');
intermodalPdfAssert(!str_contains(App\Services\IntermodalRelationData::routeLabel(['from_terminal'=>['name'=>'A'],'to_terminal'=>['name'=>'B']],['vice_versa'=>'1']),'vice versa'),'Textfassung/Zuschläge unverändert');
// Karte und Transportdiagramm entfallen generell (Nutzerentscheidung 05.11.2026).
foreach(['Transportablauf · Relation','Schematischer Verlauf aus dem gespeicherten Angebotsstand','{offer.number}'] as $text){
    intermodalPdfAssert(!str_contains($composed['body_html'],$text),'Intermodal-PDF enthält entfallenen Inhalt: '.$text);
}
intermodalPdfAssert(!str_contains($composed['body_html'],'openstreetmap')&&!str_contains($composed['body_html'],'leaflet')&&!str_contains($composed['body_html'],'overpass'),'Erfasste Intermodal-Ausgabe enthält eine Live-Kartenabhängigkeit.');
$sign=static function(array $value):array{unset($value['sha256']);$value['sha256']=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));return $value;};
$pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-tenant-intermodal-mpdf'))->render($sign($stand));
intermodalPdfAssert(str_starts_with($pdf,'%PDF-')&&strlen($pdf)>1000,'Intermodal-Dokument erzeugte keine PDF-Bytes.');
intermodalPdfAssert($guard->calls===0,'Intermodal-Dokument führte Live-Datenbankabfragen aus.');

$missing=$stand;unset($missing['intermodal_presentation']);
try{$composer->compose($missing);throw new RuntimeException('Fehlende Intermodal-Darstellung wurde akzeptiert.');}catch(DomainException){}
$missingCountry=$stand;unset($missingCountry['destination_countries']['DE']);
try{$composer->compose($missingCountry);throw new RuntimeException('Fehlender Intermodal-Ländername wurde akzeptiert.');}catch(DomainException){}
$invalid=$stand;$invalidData=$quickData;$invalidData['intermodal']['ftl_relations']='invalid';$invalid['content']['offer_block_instances'][1]['data_json']=json_encode($invalidData,JSON_THROW_ON_ERROR);
try{$composer->compose($invalid);throw new RuntimeException('Ungültige Intermodal-Relationen wurden akzeptiert.');}catch(DomainException){}
$tooMany=$stand;$tooManyData=$regularData;$tooManyData['intermodal']['rail_connection']['segments']=array_fill(0,101,$regularData['intermodal']['rail_connection']['segments'][0]);$tooManyData['intermodal']['rail_connection']['terminals']=array_fill(0,102,$regularData['intermodal']['rail_connection']['terminals'][0]);$tooMany['content']['offer_block_instances'][2]['data_json']=json_encode($tooManyData,JSON_THROW_ON_ERROR);
try{$composer->compose($tooMany);throw new RuntimeException('Zu viele Intermodal-Bahnabschnitte wurden akzeptiert.');}catch(DomainException){}
$gapped=$stand;$gappedData=$regularData;$gappedData['intermodal']['rail_connection']['segments'][0]['coords']=[[46.924,15.48],[53.54,9.99]];$gapped['content']['offer_block_instances'][2]['data_json']=json_encode($gappedData,JSON_THROW_ON_ERROR);
try{$composer->compose($gapped);throw new RuntimeException('Lückenhafter Intermodal-Gleisverlauf wurde akzeptiert.');}catch(DomainException){}

// Intermodal-Zuschläge „je Relation berechnen“ (Nutzerauftrag 05.11.2026, fünfte Runde): Beträge aus den
// erfassten Relationen derselben Gruppe, ohne Livedaten; „nur ausweisen“ bleibt ohne Relationszeilen.
$surchargeBlock=['id'=>52,'offer_id'=>7,'block_code'=>'surcharge.catalog','config_json'=>'{"editor":"service_options"}','title'=>'Zuschläge','content'=>'','data_json'=>json_encode(['editor'=>'service_options','additional_services_offer_specific'=>true,'service_options'=>[
    ['title'=>'Infrastrukturbeitrag','description'=>'','service_type'=>'surcharge','price_mode'=>'percent_freight','price_value'=>'3.00','minimum_value'=>'','countries'=>[],'relation_calculation'=>'per_relation'],
    ['title'=>'ADR-Zuschlag Katalog','description'=>'','service_type'=>'surcharge','price_mode'=>'absolute','price_value'=>'45.00','minimum_value'=>'','countries'=>[]],
]],JSON_THROW_ON_ERROR),'structure_parent_id'=>49,'sort_order'=>4];
$withSurcharge=$stand;$withSurcharge['content']['offer_block_instances'][]=$surchargeBlock;
$composedSurcharge=$composer->compose($withSurcharge)['body_html'];
$surchargeFlat=trim(preg_replace('/\s+/u',' ',str_replace("\u{00A0}",' ',html_entity_decode(strip_tags(str_replace('<',' <',$composedSurcharge)),ENT_QUOTES|ENT_HTML5,'UTF-8'))));
$surchargeStart=(int)strpos($surchargeFlat,'Infrastrukturbeitrag');$surchargePart=substr($surchargeFlat,$surchargeStart,(int)strpos($surchargeFlat,'Intermodal FTL',$surchargeStart)-$surchargeStart);
foreach(['Relation 01: Terminal Werndorf → Terminal Hamburg · ohne Fixplatz · k. A. € 37,50','Relation 02: Terminal Werndorf ⇄ Terminal Hamburg · ohne Fixplatz · load € 33,00','Relation 02: Terminal Werndorf ⇄ Terminal Hamburg · mit Fixplatz · empty € 27,00'] as $text){
    intermodalPdfAssert(str_contains($surchargePart,$text),'Berechneter Intermodal-Zuschlag fehlt: '.$text.' in '.$surchargePart);
}
intermodalPdfAssert(substr_count($surchargePart,'Relation 0')===3&&str_contains($surchargePart,'ADR-Zuschlag Katalog € 45,00'),'Nur ausweisen darf keine Relationszeilen erzeugen.');
intermodalPdfAssert($guard->calls===0,'Intermodal-Zuschläge führten Live-Datenbankabfragen aus.');

if($path=getenv('TENANT_INTERMODAL_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured tenant Intermodal PDF: FTL terminals, saved rail route, countries, symbols, limits and zero live reads passed.\n";
