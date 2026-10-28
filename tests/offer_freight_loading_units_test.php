<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
use App\Services\OfferFreightLoadingUnits as Units;
use App\Services\OfferFreightPdfDataService as Data;
use App\Views\OfferFreightPdfRenderer as Renderer;
$units=[['code'=>'EUR_80X60','short_label'=>'HP','name'=>'Halbpalette'],['code'=>'IBC','short_label'=>'IBC','name'=>'IBC Container']];
$basis=[Units::DATA=>$units,'freight_matrix_basis_pallet_type_code'=>'EUR_80X60','freight_matrix_basis_pallet_type_name'=>'Halbpalette',
 'freight_matrix_basis_pallet_length_cm'=>'80','freight_matrix_basis_pallet_width_cm'=>'60','freight_matrix_basis_pallet_height_cm'=>'200','freight_matrix_basis_weight_to'=>'300'];
foreach (['1 EUHP'=>'1 HP, IBC','ab 5 EUHP'=>'ab 5 HP, IBC','bis 4 PAL'=>'bis 4 HP, IBC','2–4 PAL'=>'2–4 HP, IBC','Komplett'=>'Komplett','WP · FP'=>'WP · FP','bis 50 kg'=>'bis 50 kg','Graz'=>'Graz'] as $old=>$new) {
 contactRoleAssert(Units::rowLabel($old,$units,'PAL')===$new, 'Wrong quantity display: '.$old);
}
foreach (['KG','LDM','SHIPMENT','PARCEL_COUNTRIES'] as $type) contactRoleAssert(Units::rowLabel('1 Einheit',$units,$type)==='1 Einheit','Unrelated quantity changed');
contactRoleAssert(Units::rowLabel('1 PAL',[],'PAL')==='1 PAL','Manual choice changed');
foreach ([['bad'], ['key'=>$units[0]], [$units[0],$units[0]]] as $bad) {
 $rejected=false; try { Units::snapshot([Units::DATA=>$bad]); } catch (DomainException $e) { $rejected=true; }
 contactRoleAssert($rejected,'Malformed snapshot accepted');
}
$grid=freightPdfGrid(6,12);
foreach ($grid as &$line) $line['customer_matrix_row_label']=$line['pallet_count'].' EUHP'; unset($line);
$prepared=Data::prepare($grid,120,$basis);
foreach (['annual','daily'] as $kind) {
 $html=Renderer::html($prepared,$kind);
 contactRoleAssert(str_contains($html,'Lademittel</th>'),'Missing header');
 contactRoleAssert(str_contains($html,'1 HP, IBC</strong>'),'Missing row abbreviations');
 contactRoleAssert(str_contains($html,'Legende: HP = Halbpalette, IBC = IBC Container'),'Missing legend');
 contactRoleAssert(str_contains($html,'Abmessungen: 80 × 60 cm'),'Shared dimensions lost');
 contactRoleAssert(!str_contains($html,'EUR_80X60 ='),'Internal code leaked');
}
$changed=$prepared;$changed['block_data'][Units::DATA][0]['name']='<script> & Name';
contactRoleAssert(str_contains(Renderer::html($changed),'HP = &lt;script&gt; &amp; Name'),'Escaping failed');
$old=$prepared;unset($old['block_data'][Units::DATA]);
contactRoleAssert(!str_contains(Renderer::html($old),'1 HP, IBC'),'Historical document reinterpreted');
if (!empty($argv[1])) {
 $out=$argv[1]; if (!is_dir($out)) mkdir($out,0777,true);
 logisticsTestBlock(120,'freight.table',$basis,0,10);
 $contactPdo->exec('CREATE TABLE IF NOT EXISTS offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT)');
 if (!isset(App\Core\DatabaseSchema::columns($contactPdo,'offer_templates')['pdf_layout_key'])) $contactPdo->exec('ALTER TABLE offer_templates ADD pdf_layout_key TEXT');
 $contactPdo->exec('INSERT OR IGNORE INTO offer_templates(id) VALUES(1)');
 foreach(['annual','daily'] as $kind) {
  $contactPdo->prepare('UPDATE offer_templates SET pdf_layout_key=? WHERE id=1')->execute([$kind]);
  $pdf=App\Services\OfferPdfGenerationService::render($contactPdo,pdfGenerationTestOffer(['template_id'=>1]),
   ['blocks'=>[freightPdfBlock(120,10,$basis)],'freight'=>$grid],
   ['font_family'=>'dejavusans','pdf_template_kind'=>$kind],null,104);
  file_put_contents($out.'/'.$kind.'.pdf',$pdf);
 }
}
echo "PASS loading units: row prefixes/ranges, quantity types, both PDF templates, legends, dimensions, escaping and historical data\n";
