<?php
declare(strict_types=1);
namespace App\Services {
    function redirect(string $url): never { throw new \TransitScaleRedirect($url); }
    function current_user_id(): int { return 104; }
    final class OfferCompanyService { public static function assertOfferBlocksAllowed(\PDO $pdo,int $id,?array $candidate=null):void {} }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\{OfferTransitScaleService as Scale,OfferServiceOptionsService as Options,OfferBlockDataService as Data,OfferBlockEditSaveService};
final class TransitScaleRedirect extends RuntimeException {}
function scaleCheck(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$p=$serviceOptionsPdo;
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach(['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column){if(!in_array($column,$columns,true))$p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');}
$base=[['label'=>'Standard','runtime'=>'24/48h','price'=>'kein Aufpreis','note'=>'Katalog']];
$p->prepare('UPDATE offer_service_options SET scale_json=? WHERE id=1')->execute([json_encode($base)]);
$catalogBefore=$p->query('SELECT * FROM offer_service_options ORDER BY id')->fetchAll();
$read=static fn()=> $p->query('SELECT * FROM offer_block_instances WHERE id=11')->fetch();
$save=static function(array $post)use($p,$read):array{$_POST=$post+['save_action'=>'save','edit_status'=>'complete'];try{(new OfferBlockEditSaveService())->handle($p,1,11,$read(),0);}catch(TransitScaleRedirect $e){scaleCheck(str_contains($e->getMessage(),'saved=1'),'Saved navigation');}return Data::instanceData($read());};
$changed=[['label'=>'Österreich <Test>','runtime'=>'12h','price'=>'7,50 %','note'=>'Nur bis 6 Paletten'],['label'=>'Sonderfall','runtime'=>'48h','price'=>'auf Anfrage','note'=>'A | B & C']];
$data=$save(['selected_service_id'=>1,'transit_scale_original'=>[1=>json_encode($base)],'transit_scale_rows'=>[1=>$changed]]);
scaleCheck($data['transit_scale_overrides'][1]===$changed,'Actual save/reload lost structured rows');
$output=Options::outputItems($read(),$data);
scaleCheck($output[0]['scale_rows']===$changed && $output[0]['included']===true && $output[0]['price_value']==='','PDF input loses overrides or changes included service');
$html=App\Views\OfferServiceOptionsRenderer::pdfHtml($read(),$output,['AT'=>'Österreich']);
foreach(['Österreich &lt;Test&gt;','12h','7,50 %','Nur bis 6 Paletten','Sonderfall','48h','auf Anfrage','A | B &amp; C'] as $value)scaleCheck(str_contains($html,$value),'Missing PDF field '.$value);
$model=Options::formData([],'service',$read(),$data);
scaleCheck($model['view']==='transit-form' && $model['services'][0]['scale_rows']===$changed,'Reloaded editor missing offer values');
$view=App\Views\OfferServiceOptionsRenderer::optionsFormHtml($model);
scaleCheck(str_contains($view,'Staffel-Datenbasis') && str_contains($view,'Österreich &lt;Test&gt;'),'Real form missing editable scale');
scaleCheck(!str_contains($view,'<textarea'),'Structured fields must not introduce a text editor');
$older=$save(['selected_service_id'=>1]);scaleCheck($older['transit_scale_overrides'][1]===$changed,'Old form lost stored override');
$empty=$save(['selected_service_id'=>1,'transit_scale_original'=>[1=>json_encode($changed)]]);
scaleCheck(array_key_exists(1,$empty['transit_scale_overrides']) && $empty['transit_scale_overrides'][1]===[],'Explicit empty scale not retained');
scaleCheck(Options::outputItems($read(),$empty)[0]['scale_rows']===[],'Empty scale refilled from catalog');
$unchanged=Scale::fromPost($read(),[],['selected_service_id'=>1,'transit_scale_original'=>[1=>json_encode($base)],'transit_scale_rows'=>[1=>$base]]);
scaleCheck($unchanged===[],'Untouched form freezes catalog data');
$other=['transit_scale_overrides'=>[7=>$changed]];
scaleCheck(Scale::fromPost($read(),$other,['selected_service_id'=>1,'transit_scale_original'=>[7=>json_encode($base)],'transit_scale_rows'=>[7=>[]]])===$other['transit_scale_overrides'],'Mismatched selection changed another service');
scaleCheck($p->query('SELECT * FROM offer_service_options ORDER BY id')->fetchAll()===$catalogBefore,'Central catalog changed');
scaleCheck(Scale::rows([['label'=>['invalid'],'runtime'=>'24h']])[0]['label']==='','Malformed nested data');
if (isset($argv[1])) {
    $css=(new App\Views\ViewRenderer())->render('offers/pdf/styles',['settings'=>['font_size_heading'=>12], 'marginLeft'=>20,'marginRight'=>20,'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2]);
    $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-transit-scale-mpdf','default_font'=>'dejavusans','margin_left'=>20,'margin_right'=>20]);
    $pdf->WriteHTML($css, Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->WriteHTML('<h1>Laufzeiten – synthetische Prüfung</h1>'.$html);
    $pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
}
echo "PASS transit scale: actual save/readback, all PDF fields, per-service selection, old forms, explicit empty, unchanged defaults and catalog preservation.\n";
}
