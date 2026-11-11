<?php
declare(strict_types=1);
// Seitenumbruch je Relation im Intermodal-Baustein wie im SPOT-Baustein (Nutzerentscheidung 10.11.2026):
// Speichern/Lesen, Markerplatzierung, echte mPDF-Seitenzahl, Editorfeld und kompletter Mandanten-PDF-Weg.
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/Helpers/helpers.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Services\IntermodalRelationData as Data;
use App\Views\IntermodalRelationPdfRenderer as Pdf;
use App\Views\OfferContentRenderer as Content;

$assert=static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$marker=trim(Content::pageBreakHtml());
$theme=['primary'=>'#82BC21'];
// Nie die Projekt-.env verwenden: gemeinsame Verbindung von Anfang an auf eine leere In-Memory-SQLite setzen.
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]));

// 1. Formularwerte und gespeicherte Werte normalisieren; fehlend/ungültig = „Kein Umbruch“ (bisheriges Verhalten).
foreach (['none','before','after','both'] as $mode) {
    $assert(Data::fromPost(['relation_page_break'=>$mode])['relation_page_break']===$mode,'fromPost übernimmt '.$mode);
    $assert(Data::view(['relation_page_break'=>$mode])['relation_page_break']===$mode,'view liest '.$mode);
}
foreach ([null,'','invalid','<script>',['before'],1] as $invalid) {
    $assert(Data::fromPost(['relation_page_break'=>$invalid])['relation_page_break']==='none','Ungültiger Wert wird „none“');
}
$assert(Data::fromPost([])['relation_page_break']==='none' && Data::view([])['relation_page_break']==='none','Alte Formulare/Bestandsdaten ohne Feld: kein Umbruch');

// 2. Markerplatzierung im Renderer.
$relation=static function(string $name,string $mode): array {
    return ['quantity'=>'1','load_equipment_code'=>'IM_SATTEL','load_equipment_label'=>'Sattelauflieger','description'=>'Ladung '.$name,
        'prices'=>[['fixed_slot'=>'0','load_state'=>'loaded','price'=>'100']],'relation_page_break'=>$mode,
        'from_terminal'=>['name'=>'Start '.$name],'to_terminal'=>['name'=>'Ziel '.$name],'sender_stops'=>[],'recipient_stops'=>[]];
};
$data=['variant'=>'neutral'];
$render=static fn(array $relations): string => Pdf::html($data,$relations,null,$theme);
$plain=$render([$relation('A','none'),$relation('B','none')]);
$assert(substr_count($plain,$marker)===0,'Ohne Auswahl kein Umbruch');
$assert(str_contains($plain,'margin:8mm 0 0 0;'),'Bisheriger Abstand zwischen Relationen bleibt ohne Umbruch');
foreach (['none'=>0,'before'=>1,'after'=>1,'both'=>2] as $mode=>$breaks) {
    $html=$render([$relation('A','none'),$relation('B',$mode),$relation('C','none')]);
    $assert(substr_count($html,$marker)===$breaks,'Anzahl Umbrüche für '.$mode);
    $segments=explode($marker,$html);
    $segmentWithB=$mode==='before'||$mode==='both' ? 1 : 0;
    $assert(str_contains($segments[$segmentWithB],'Start B'),'Relation B steht im richtigen Abschnitt bei '.$mode);
    $assert(str_contains($segments[$segmentWithB],'Start A')===($segmentWithB===0),'Relation A nur ohne Umbruch davor im selben Abschnitt wie B bei '.$mode);
    if ($mode==='after') { $assert(str_contains($segments[1],'Start C') && !str_contains($segments[1],'Start B'),'Nach B beginnt C auf neuer Seite'); }
    $pdf=new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-intermodal-page-break-mpdf']);
    \App\Services\OfferPdfGenerationService::writeHtmlSegmented($pdf,'<p>Vorher</p>'.$html.'<p>Nachher</p>');
    $assert($pdf->page===1+$breaks,'Echte PDF-Seitenzahl für '.$mode.': '.$pdf->page);
}
$adjacent=$render([$relation('A','after'),$relation('B','before')]);
$assert(substr_count($adjacent,$marker)===1,'„Nach“ + „Vor“ benachbart: nur ein Umbruch');
$assert(substr_count($adjacent,'margin:3mm 0 0 0;')===2,'Relation auf neuer Seite beginnt mit dem Abstand der ersten Relation');
foreach (explode($marker,$render([$relation('A','both'),$relation('B','both')])) as $segment) {
    $assert(substr_count($segment,'<div')===substr_count($segment,'</div>') && substr_count($segment,'<table')===substr_count($segment,'</table>'),'Jeder Abschnitt ist in sich geschlossen');
}

// 2b. Kopflinie (Nutzerentscheidung 10.11.2026): mPDF simpleTables ignoriert Zellrahmen, daher HR-Zeile im Tabellenkopf.
$slotRelation=$relation('S','none');$slotRelation['prices'][0]['fixed_slot']='1';$slotRelation['fixed_slots']=['tue'=>['export'=>'1','import'=>'1']];
$withSlots=$render([$slotRelation]);
$assert(preg_match_all('~</tr><tr><td colspan="4"[^>]*><hr style="[^"]*#c3cad3[^"]*"></td></tr></thead>~',$withSlots)===1,'Kopflinie unter „Ladeeinheit | Fixplatz | Zustand | Preis“ als HR');
$assert(preg_match_all('~</tr><tr><td colspan="6"[^>]*><hr style="[^"]*#c3cad3[^"]*"></td></tr></thead>~',$withSlots)===1,'Kopflinie unter „Fixplätze je Werktag … Fr“ als HR');
$assert(!preg_match('~<th style="[^"]*border-bottom~',$withSlots),'Keine Zellrahmen-Linie mehr am Tabellenkopf (würde ohne simpleTables doppelt erscheinen)');

// 3. Editorfeld: oben im Relationsinhalt, gespeicherter Wert ausgewählt.
$form=(new \App\Views\ViewRenderer())->render('intermodal/relation',['index'=>0,'relation'=>$relation('A','after'),'terminals'=>[],'equipment'=>[],'catalog'=>[],'includedCatalog'=>[]]);
$assert(str_contains($form,'name="spot_request_ftl_relations[0][relation_page_break]"'),'Editorfeld vorhanden');
$assert(str_contains($form,'<option value="after" selected>Nach der Relation</option>'),'Gespeicherter Wert ausgewählt');
foreach (['Kein Umbruch','Vor der Relation','Nach der Relation','Vor und nach der Relation'] as $label) { $assert(str_contains($form,'>'.$label.'</option>'),'Option '.$label); }
$assert(strpos($form,'relation_page_break')<strpos($form,'w-intermodal-relation__route'),'Feld steht oben im Inhalt vor dem Terminalpaar');
$assert(strpos($form,'relation_page_break')>strpos($form,'wc-accordion__body'),'Feld steht im Inhalt, nicht im Akkordeonkopf');

// 4. Kompletter Mandanten-PDF-Weg (Baustein in Logistikgruppe): Umbruch erzeugt genau eine zusätzliche Seite.
$tenantRelation=static fn(string $mode): array => ['quantity'=>'3','load_equipment_code'=>'IM_SATTEL','load_equipment_label'=>'Sattelauflieger kranbar','loading_type'=>'crane','description'=>'',
    'vice_versa'=>'0','adr'=>'0','b2c'=>'0','aviso'=>'0','pallet_exchange'=>'0','prices'=>[['fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.100,00']],
    'relation_page_break'=>$mode,'from_terminal_id'=>'11','to_terminal_id'=>'12','sender_stops'=>[],'recipient_stops'=>[],
    'from_terminal'=>['terminal_id'=>11,'name'=>'Terminal Werndorf','city'=>'Werndorf','country'=>'AT'],'to_terminal'=>['terminal_id'=>12,'name'=>'Terminal Hamburg','city'=>'Hamburg','country'=>'DE']];
$parent=['id'=>49,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Logistik-Leistungen','content'=>'','data_json'=>'{}','sort_order'=>1];
$block=static fn(string $mode): array => ['id'=>50,'offer_id'=>7,'block_code'=>'intermodal.delivery','title'=>'Intermodal','content'=>'','structure_parent_id'=>49,'sort_order'=>2,
    'data_json'=>json_encode(['editor'=>'intermodal_route','intermodal'=>['entry_mode'=>'ftl_terminals','variant'=>'neutral','ftl_relations'=>[$tenantRelation('none'),$tenantRelation($mode)]]],JSON_THROW_ON_ERROR)];
$design=App\Tenancy\TenantDesignCatalog::defaults();
$captureDb=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$captureDb->exec('CREATE TABLE freight_countries(country_code TEXT PRIMARY KEY,name TEXT);INSERT INTO freight_countries VALUES("AT","Österreich"),("DE","Deutschland")');
$structure=['blocks'=>[$parent,$block('none')]];
$captureDb->beginTransaction();
$countries=(new App\Tenancy\TenantOfferPdfCountries($captureDb))->capture($structure);
$presentation=(new App\Tenancy\TenantOfferPdfIntermodalPresentation(dirname(__DIR__)))->capture(1,$structure,['tenant_id'=>1,'values'=>$design]);
$captureDb->commit();
$guard=new class extends PDO{public int $calls=0;public function __construct(){}
    public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}
    public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
$sign=static function(array $value):array{unset($value['sha256']);$value['sha256']=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));return $value;};
$pages=[];$markers=[];
foreach (['none','before'] as $mode) {
    $stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>$design],
        'structure_rules'=>App\Services\OfferStructureService::defaultRules(),'destination_countries'=>$countries,'intermodal_presentation'=>$presentation,
        'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetischer Kunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
        'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
        'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'TEST-IM-PB','title'=>'Synthetisches Angebot','offer_date'=>'2026-11-10','valid_until'=>'2026-12-31'],
            'offer_block_instances'=>[$parent,$block($mode)],'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[]]];
    $body=(new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html'];
    $markers[$mode]=substr_count($body,$marker);
    $bytes=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-intermodal-page-break-mpdf'))->render($sign($stand));
    $assert(str_starts_with($bytes,'%PDF-'),'PDF-Bytes für '.$mode);
    $pages[$mode]=preg_match_all('~/Type\s*/Page[^s]~',$bytes);
}
$assert($markers['before']===$markers['none']+1,'Mandanten-Dokument: genau ein zusätzlicher Umbruch ('.json_encode($markers).')');
$assert($pages['before']===$pages['none']+1,'Mandanten-PDF: genau eine zusätzliche Seite ('.json_encode($pages).')');
$assert($guard->calls===0,'Keine Live-Datenbankabfragen');
echo "intermodal relation page break test passed\n";
