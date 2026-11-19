<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Staffel-Datenbasis auch je weiterer Laufzeit im Angebot bearbeitbar.
namespace App\Services {
    function redirect(string $url): never { throw new \AdditionalTransitScaleRedirect($url); }
    function current_user_id(): int { return 104; }
    final class OfferCompanyService { public static function assertOfferBlocksAllowed(\PDO $pdo,int $id,?array $candidate=null):void {} }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\{OfferAdditionalTransitService as Transit,OfferServiceOptionsService as Options,OfferBlockDataService as Data,OfferBlockEditSaveService};
use App\Views\{OfferServiceOptionsRenderer as Renderer,ViewRenderer};
final class AdditionalTransitScaleRedirect extends RuntimeException {}
function addScaleCheck(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$p=$serviceOptionsPdo;
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach(['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column){if(!in_array($column,$columns,true))$p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');}
foreach ([[7,'Express AT','transit_time','ltl','["AT"]','25',1],[12,'Fix Day AT','transit_time','ltl','["AT"]','0',1]] as $row) $insert->execute($row);
$p->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$catalogScale=[['label'=>'Anmeldung der Sendung','runtime'=>'Tag A bis 15 Uhr','price'=>'','note'=>'']];
$p->prepare('UPDATE offer_service_options SET scale_json=? WHERE id=7')->execute([json_encode($catalogScale,JSON_THROW_ON_ERROR)]);
$catalogBefore=$p->query('SELECT * FROM offer_service_options ORDER BY id')->fetchAll();
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$read=static fn():array=>$p->query('SELECT * FROM offer_block_instances WHERE id=10')->fetch();

// Katalogstaffel kommt unverändert in Editor und PDF-Vorgabe.
$items=Transit::forEditing($block,[]);
addScaleCheck(array_column($items,'source_service_id')===[7,12],'Unexpected alternatives.');
addScaleCheck($items[0]['scale_rows']===$catalogScale && $items[1]['scale_rows']===[],'Catalog scale missing in alternatives.');

// Editor: eigene Feldnamen je weiterer Laufzeit, Präsenzmarker, gemeinsame Bedienelemente.
$data=['service_options_source'=>'offer_snapshot','service_options'=>Options::additionalServicesSnapshotForBlock($block)];
$html=Renderer::optionsFormHtml(Options::formData($data['service_options'],'service',$block+['data_json'=>json_encode($data)],$data));
foreach (['name="additional_transit_scale_present[7]"','name="additional_transit_scale_present[12]"','name="additional_transit_scale_rows[7][0][label]" value="Anmeldung der Sendung"','name="additional_transit_scale_rows[12][0][label]" value=""','data-transit-scale-editor','transit-scale-editor.js?v=','Gilt für diese weitere Laufzeit in diesem Angebot.'] as $needle) {
    addScaleCheck(str_contains($html,$needle),'Editor missing '.$needle);
}
addScaleCheck(!str_contains($html,'name="transit_scale_rows[') && !str_contains($html,'transit_scale_original['),'Additional editor reuses included-service field names.');
addScaleCheck(substr_count($html,'data-transit-scale="7"')===1 && !preg_match('/data-transit-scale="7"[^>]*disabled/',$html),'Additional scale fieldset missing or disabled.');
addScaleCheck(strpos($html,'name="transit_description[7]"')<strpos($html,'name="additional_transit_scale_rows[7][0][label]"'),'Scale editor must follow the description.');

// Gemeinsame Vorlage: Ausgabe für die enthaltene Leistung bleibt byte-gleich zum Ausgangsstand.
$baseViews=getenv('TRANSIT_SCALE_BASE_VIEWS');
if ($baseViews) {
    $service=['id'=>1,'scale_rows'=>$catalogScale];
    foreach ([1,7] as $selectedId) {
        $old=(new ViewRenderer($baseViews))->render('offers/service-options/transit-scale',['service'=>$service,'selectedId'=>$selectedId]);
        $new=(new ViewRenderer())->render('offers/service-options/transit-scale',['service'=>$service,'selectedId'=>$selectedId]);
        addScaleCheck($old===$new,'Included-service scale editor output changed (selected '.$selectedId.').');
    }
}

// Speichern und erneutes Laden über den echten Speicherweg.
$zones=[['label'=>'Zone 1','runtime'=>'Regellaufzeit 1-3 Werktage','price'=>'','note'=>'ohne Zeitfensterbuchung'],['label'=>'Zone 2 – 6','runtime'=>'Regellaufzeit 3-5 Werktage','price'=>'','note'=>'ohne Zeitfensterbuchung <Test> & Co']];
$post=['additional_transit_present'=>'1'];
foreach ($items as $item) foreach (['title','transit_time','description','price_mode','price_value','minimum_value'] as $field) $post['transit_'.$field][$item['source_service_id']]=$item[$field];
$post['additional_transit_scale_present']=[7=>'1',12=>'1'];
$post['additional_transit_scale_rows']=[7=>array_merge($catalogScale,$zones),12=>[['label'=>'','runtime'=>'','price'=>'','note'=>'']]];
$p->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10')->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
$save=static function(array $post)use($p,$read):array{
    $_POST=$post+['save_action'=>'save','edit_status'=>'complete'];
    try{(new OfferBlockEditSaveService())->handle($p,1,10,$read(),0);}catch(AdditionalTransitScaleRedirect $e){addScaleCheck(str_contains($e->getMessage(),'saved=1'),'Save did not succeed: '.$e->getMessage());}
    return Data::effectiveInstanceData($read());
};
$loaded=$save($post);
$saved=$loaded['additional_transit_options']??null;
addScaleCheck(is_array($saved) && $saved[0]['scale_rows']===array_merge($catalogScale,$zones),'Saved/reloaded scale rows differ.');
addScaleCheck($saved[1]['scale_rows']===[],'Empty template row stored as scale.');
addScaleCheck($p->query('SELECT * FROM offer_service_options ORDER BY id')->fetchAll()===$catalogBefore,'Central catalog changed.');
$reloaded=Renderer::optionsFormHtml(Options::formData($loaded['service_options'],'service',$read(),$loaded));
addScaleCheck(str_contains($reloaded,'name="additional_transit_scale_rows[7][2][note]" value="ohne Zeitfensterbuchung &lt;Test&gt; &amp; Co"'),'Reopened editor misses saved rows.');

// Ältere offene Formulare ohne Präsenzmarker behalten die gespeicherte Staffel.
$older=$post; unset($older['additional_transit_scale_present'],$older['additional_transit_scale_rows']);
addScaleCheck(Transit::fromPost($block,$loaded,$older)[0]['scale_rows']===$saved[0]['scale_rows'],'Old form dropped saved scale.');
// Alle Zeilen entfernt: Marker ohne Zeilen speichert eine leere Staffel, keine Katalog-Wiederbefüllung.
$cleared=$post; $cleared['additional_transit_scale_rows']=[12=>[]];
$clearedItems=Transit::fromPost($block,$loaded,$cleared);
addScaleCheck($clearedItems[0]['scale_rows']===[] && Transit::forOutput($block,['additional_transit_options'=>$clearedItems])[0]['scale_rows']===[],'Removing all rows refilled scale.');
foreach ([['additional_transit_scale_rows'=>'x'],['additional_transit_scale_present'=>'x'],['additional_transit_scale_rows'=>[7=>'x']]] as $bad) {
    try { Transit::fromPost($block,$loaded,array_replace($post,$bad)); throw new LogicException('Invalid scale accepted'); } catch (RuntimeException $expected) {}
}
addScaleCheck(Transit::fromPost($block,$loaded,array_replace($post,['additional_transit_scale_rows'=>[7=>[['label'=>['x'],'runtime'=>'24h']]]]))[0]['scale_rows']===[['label'=>'','runtime'=>'24h','price'=>'','note'=>'']],'Malformed nested scale value.');

// PDF: Staffel im bestehenden Dreispaltenraster unter der weiteren Laufzeit (Wenzel- und Mandantenweg).
$output=Options::outputItems($read(),$loaded);
$pdf=Renderer::pdfHtml($read(),$output,['AT'=>'Österreich']);
foreach (['Weitere Laufzeiten','Zone 1','Regellaufzeit 1-3 Werktage','Zone 2 – 6','Regellaufzeit 3-5 Werktage','ohne Zeitfensterbuchung &lt;Test&gt; &amp; Co','service-scale-grid'] as $needle) addScaleCheck(str_contains($pdf,$needle),'PDF missing '.$needle);
addScaleCheck(strpos($pdf,'Express AT')<strpos($pdf,'Zone 1') && strpos($pdf,'Zone 1')<strpos($pdf,'Fix Day AT'),'PDF scale not below its alternative.');
$tenantRows=(new App\Tenancy\TenantOfferPdfServiceScales())->rows($saved[0]);
addScaleCheck($tenantRows===$saved[0]['scale_rows'],'Tenant PDF rejects saved scale.');
if (isset($argv[1])) {
    $css=(new ViewRenderer())->render('offers/pdf/styles',['settings'=>['font_size_heading'=>12],'marginLeft'=>20,'marginRight'=>20,'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2]);
    $mpdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-additional-transit-scale-mpdf','default_font'=>'dejavusans','margin_left'=>20,'margin_right'=>20]);
    $mpdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
    $mpdf->WriteHTML('<h1>Weitere Laufzeiten – synthetische Prüfung</h1>'.$pdf);
    $mpdf->Output($argv[1],Mpdf\Output\Destination::FILE);
}
echo "PASS additional transit scale: editor fields, unchanged included editor, real save/readback, old forms, explicit empty, invalid input, catalog unchanged, Wenzel and tenant PDF.\n";
}
