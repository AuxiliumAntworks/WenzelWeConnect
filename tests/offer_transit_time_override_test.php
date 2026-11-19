<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Die einfache Laufzeit der enthaltenen Leistung ist im Laufzeit-Baustein je Angebot
// bearbeitbar (Feld über der Staffel-Datenbasis); der zentrale Katalog bleibt unverändert.
namespace App\Services {
    function redirect(string $url): never { throw new \TransitTimeRedirect($url); }
    function current_user_id(): int { return 104; }
    final class OfferCompanyService { public static function assertOfferBlocksAllowed(\PDO $pdo,int $id,?array $candidate=null):void {} }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\{OfferTransitScaleService as Scale,OfferServiceOptionsService as Options,OfferBlockDataService as Data,OfferBlockEditSaveService};
use App\Views\OfferServiceOptionsRenderer as Renderer;
final class TransitTimeRedirect extends RuntimeException {}
function timeCheck(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$p=$serviceOptionsPdo;
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach(['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column){if(!in_array($column,$columns,true))$p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');}
$catalogBefore=$p->query('SELECT * FROM offer_service_options ORDER BY id')->fetchAll();
$read=static fn()=> $p->query('SELECT * FROM offer_block_instances WHERE id=11')->fetch();
$save=static function(array $post)use($p,$read):array{$_POST=$post+['save_action'=>'save','edit_status'=>'complete'];try{(new OfferBlockEditSaveService())->handle($p,1,11,$read(),0);}catch(TransitTimeRedirect $e){timeCheck(str_contains($e->getMessage(),'saved=1'),'Saved navigation');}return Data::instanceData($read());};

// Editor: Feld vorbelegt mit dem Katalogwert, über der Staffel-Datenbasis, nur für die gewählte Leistung aktiv.
$model=Options::formData([],'service',$read(),Data::instanceData($read()));
timeCheck($model['view']==='transit-form','Transit editor expected');
$view=Renderer::optionsFormHtml($model);
timeCheck(str_contains($view,'name="transit_time_value[1]" value="24/48h"'),'Field not prefilled from catalog');
timeCheck(str_contains($view,'name="transit_time_original[1]" value="24/48h"'),'Original marker missing');
timeCheck(strpos($view,'transit_time_value[1]') < strpos($view,'<legend class="uk-legend">Staffel-Datenbasis'),'Field must stand above the scale');
timeCheck(preg_match('/<fieldset[^>]*data-transit-scale="1"(?![^>]*disabled)[^>]*>\s*<input type="hidden" name="transit_time_original\[1\]"/',$view)===1,'Selected service field must be enabled');

// Unverändertes Speichern friert den Katalogwert nicht ein.
$data=$save(['selected_service_id'=>1,'transit_time_original'=>[1=>'24/48h'],'transit_time_value'=>[1=>'24/48h']]);
timeCheck(($data['transit_time_overrides'] ?? null)===[],'Unchanged save stored an override');

// Geänderter Wert: speichern, neu laden, Editor, PDF und Text.
$data=$save(['selected_service_id'=>1,'transit_time_original'=>[1=>'24/48h'],'transit_time_value'=>[1=>'  48 - 72 <Stunden> ']]);
timeCheck($data['transit_time_overrides']===[1=>'48 - 72 <Stunden>'],'Save/reload lost override');
$output=Options::outputItems($read(),$data);
timeCheck($output[0]['transit_time']==='48 - 72 <Stunden>' && $output[0]['included']===true && $output[0]['price_value']==='','Output ignores override');
$html=Renderer::pdfHtml($read(),$output,['AT'=>'Österreich']);
timeCheck(str_contains($html,'>48 - 72 &lt;Stunden&gt;</div>') && !str_contains($html,'24/48h'),'PDF shows catalog instead of offer value');
timeCheck(str_contains(Renderer::plain($read(),$output,['AT'=>'Österreich']),'Laufzeit: 48 - 72 <Stunden>'),'Plain output misses override');
$view=Renderer::optionsFormHtml(Options::formData([],'service',$read(),$data));
timeCheck(str_contains($view,'name="transit_time_value[1]" value="48 - 72 &lt;Stunden&gt;"'),'Reloaded editor misses offer value');

// Älteres offenes Formular ohne Feld behält den gespeicherten Wert, Staffel unberührt.
$older=$save(['selected_service_id'=>1]);
timeCheck($older['transit_time_overrides']===[1=>'48 - 72 <Stunden>'],'Old form lost stored override');
timeCheck(($older['transit_scale_overrides'] ?? [])===[],'Scale changed by time field');

// Bewusst leer: bleibt leer, kein Rückfall auf den Katalog.
$empty=$save(['selected_service_id'=>1,'transit_time_original'=>[1=>'48 - 72 <Stunden>'],'transit_time_value'=>[1=>'']]);
timeCheck($empty['transit_time_overrides']===[1=>''],'Explicit empty not retained');
$emptyHtml=Renderer::pdfHtml($read(),Options::outputItems($read(),$empty),['AT'=>'Österreich']);
// Wie eine Katalogleistung ohne Laufzeit: bestehende Ausgabe „gemäß Vereinbarung“.
timeCheck(str_contains($emptyHtml,'>gemäß Vereinbarung</div>') && !str_contains($emptyHtml,'24/48h'),'Empty value refilled from catalog');

// Staffel und Laufzeit gemeinsam.
$rows=[['label'=>'Zone 1','runtime'=>'1-3 Werktage','price'=>'','note'=>'']];
$both=$save(['selected_service_id'=>1,'transit_time_original'=>[1=>''],'transit_time_value'=>[1=>'3-4 Werktage'],'transit_scale_original'=>[1=>'[]'],'transit_scale_rows'=>[1=>$rows]]);
$item=Options::outputItems($read(),$both)[0];
timeCheck($item['transit_time']==='3-4 Werktage' && $item['scale_rows']===$rows,'Time and scale together failed');

// Fremde/abweichende Auswahl und ungültige Eingaben.
$other=['transit_time_overrides'=>[7=>'12h']];
timeCheck(Scale::timeFromPost($read(),$other,['selected_service_id'=>1,'transit_time_original'=>[7=>'a'],'transit_time_value'=>[7=>'b']])===[7=>'12h'],'Mismatched selection changed another service');
timeCheck(Scale::timeFromPost($read(),[],['selected_service_id'=>1,'transit_time_original'=>[1=>'a'],'transit_time_value'=>[1=>['x']]])===[],'Malformed value accepted');
timeCheck(Scale::timeFromPost(['block_code'=>'surcharge.additional_services'],[],['selected_service_id'=>1,'transit_time_original'=>[1=>'a'],'transit_time_value'=>[1=>'b']])===[],'Non-transit block stored override');
timeCheck(Scale::timeOverrides(['transit_time_overrides'=>['x'=>'a',0=>'b',3=>['c'],4=>' d ']])===[4=>'d'],'Malformed stored data');

timeCheck($p->query('SELECT * FROM offer_service_options ORDER BY id')->fetchAll()===$catalogBefore,'Central catalog changed');
if (isset($argv[1])) {
    $css=(new App\Views\ViewRenderer())->render('offers/pdf/styles',['settings'=>['font_size_heading'=>12], 'marginLeft'=>20,'marginRight'=>20,'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2]);
    $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-transit-time-mpdf','default_font'=>'dejavusans','margin_left'=>20,'margin_right'=>20]);
    $pdf->WriteHTML($css, Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->WriteHTML('<h1>Laufzeit je Angebot – synthetische Prüfung</h1>'.Renderer::pdfHtml($read(),[$item],['AT'=>'Österreich']));
    $pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
}
echo "PASS transit time override: prefilled editor above scale, unchanged save, save/reload, PDF/text, old forms, explicit empty, with scale, invalid input, catalog unchanged.\n";
}
