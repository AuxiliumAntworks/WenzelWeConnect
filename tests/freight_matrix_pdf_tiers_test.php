<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_pdf_spacing_test.php';
use App\Services\FreightMatrixPdfSpacingTiers as Tiers;
use App\Services\FreightMatrixPdfSpacingService as Spacing;
use App\Services\OfferFreightPdfDataService as Data;
use App\Views\OfferFreightPdfRenderer as Matrix;
use App\Views\OfferPdfDocumentRenderer as Document;
$raw='[{"from_rows":"25","padding_mm":"0,20"},{"from_rows":"8","padding_mm":"0,7"},{"from_rows":"50","padding_mm":"0"}]';
$tiers=Tiers::parse($raw);
orderingAssertSame([8,25,50],array_column($tiers,'from_rows'),'Tiers not sorted');
foreach([0=>null,7=>null,8=>0.7,24=>0.7,25=>0.2,49=>0.2,50=>0.0,1000001=>0.0] as $count=>$expected)orderingAssertSame($expected,Tiers::padding($tiers,$count),'Inclusive threshold '.$count);
orderingAssertSame([],Tiers::parse('[]'),'Explicit empty must disable tiers');
orderingAssertSame('[{"from_rows":11,"padding_mm":0.2}]',Tiers::initial(null,0.5,0.2),'Initial legacy spacing must retain smaller general value');
foreach(['null','{}','invalid','[{"from_rows":0,"padding_mm":1}]','[{"from_rows":1.5,"padding_mm":1}]','[{"from_rows":"","padding_mm":1}]','[{"from_rows":5,"padding_mm":""}]','[{"from_rows":5,"padding_mm":11}]','[{"from_rows":5,"padding_mm":"1; color:red"}]','[{"from_rows":5,"padding_mm":0.123}]','[{"from_rows":5,"padding_mm":0.4},{"from_rows":"05","padding_mm":0.3}]',json_encode(array_fill(0,101,['from_rows'=>1,'padding_mm'=>1]))] as $bad){
 try{Tiers::parse($bad);throw new RuntimeException('Invalid tiers accepted: '.$bad);}catch(InvalidArgumentException){}
}
contactTestSettings(['pdf_freight_matrix_row_padding_mm'=>'1',Spacing::KEY=>'0.5',Tiers::KEY=>$raw]);
$queries=$contactPdo->queryCount;
$configuration=Spacing::readSettings($contactPdo,7,true);
orderingAssertSame(1,$contactPdo->queryCount-$queries,'Tier setting must remain one query per document');
orderingAssertSame($tiers,$configuration['tiers'],'Read canonical tiers');
$css=Document::styles($settings+['freight_matrix_spacing'=>$configuration]);
contactRoleAssert(!str_contains($css,'freight-matrix-large tbody'),'Old rule overrides explicit tiers');
foreach(['annual','daily'] as $kind)foreach([1,7,8,11,24,25,49,50,80] as $count){
 $html=Matrix::html(Data::prepare(freightPdfGrid(4,$count),120),$kind,$tiers);
 $dom=new DOMDocument();$dom->loadHTML($html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
 orderingAssertSame($count,$xp->query('//tbody/tr[td/strong]')->length,'Data row count '.$kind.'/'.$count);
 $expected=Tiers::padding($tiers,$count);
 foreach($xp->query('//tbody/tr[td/strong]/td') as $td){
  if($expected===null)contactRoleAssert(!str_contains($td->getAttribute('style'),'padding-top:'),'Below threshold changed');
  else contactRoleAssert(str_contains($td->getAttribute('style'),'padding-top:'.number_format($expected,2,'.','').'mm;'),'Wrong data padding '.$count);
 }
 foreach($xp->query('//thead//th') as $th)contactRoleAssert(!str_contains($th->getAttribute('style'),'padding-top:'),'Table header changed');
 foreach($xp->query('//tr/td[@colspan]') as $td)contactRoleAssert(!str_contains($td->getAttribute('style'),'padding-top:'),'Rule row changed');
}
// No implicit clamp for an explicitly selected tier; its value is exactly the one selected.
contactRoleAssert(str_contains(Matrix::html(Data::prepare(freightPdfGrid(2,12),120),'annual',Tiers::parse('[{"from_rows":1,"padding_mm":2}]')),'padding-top:2.00mm'),'Explicit value not applied');
$captured=$matrixStand;$captured['pdf_settings']['freight_matrix_row_spacing_tiers']=Tiers::json($raw);
$queries=$contactPdo->queryCount;
$result=(new App\Tenancy\TenantOfferPdfMatrices())->render($captured);
contactRoleAssert(str_contains($result[1]['html'],'padding-top:0.70mm'),'Snapshot tiers ignored');
$capturedCss=(new App\Tenancy\TenantOfferPdfLayout())->build($captured)['css'];
contactRoleAssert(!str_contains($capturedCss,'freight-matrix-large tbody'),'Snapshot old CSS remained');
orderingAssertSame($queries,$contactPdo->queryCount,'Captured tiers queried live settings');
$captured['pdf_settings']['tenant_id']=8;
try{Spacing::capturedTiers($captured);throw new RuntimeException('Foreign tier snapshot accepted');}catch(DomainException){}
$prepared=Data::prepare(freightPdfGrid(4,6),120);$prepared['groups']=array_merge($prepared['groups'],$prepared['groups']);
contactRoleAssert(!str_contains(Matrix::html($prepared,'annual',$tiers),'padding-top:'),'Separate matrix counts combined');
// Old snapshot still selects the old exact 11-row rule even after live tiers change.
contactRoleAssert(str_contains((new App\Tenancy\TenantOfferPdfMatrices())->render($matrixStand)[1]['html'],'freight-matrix-large'),'Old snapshot matrix changed');
contactRoleAssert(str_contains((new App\Tenancy\TenantOfferPdfLayout())->build($matrixStand)['css'],'padding-top:0.35mm'),'Old snapshot value changed');
// Exercise both document call sites, not just the final table renderer.
$offer=pdfGenerationTestOffer(['tenant_id'=>7]);
$block=freightPdfBlock();
$documentRows=['blocks'=>[$block],'freight'=>freightPdfGrid(4,25)];
foreach(['annual','daily'] as $kind){
 $renderSettings=$settings+['pdf_template_kind'=>$kind,'freight_matrix_spacing'=>$configuration];
 contactRoleAssert(str_contains(Document::bodyHtml($offer,$documentRows,$renderSettings,null),'padding-top:0.20mm'),'Document tier forwarding '.$kind);
 contactRoleAssert(str_contains(App\Views\OfferLogisticsPdfRenderer::childPdfHtml($block,[], $offer,$documentRows,null,$renderSettings),'padding-top:0.20mm'),'Logistics tier forwarding '.$kind);
}
$contactPdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT); INSERT INTO app_tenants VALUES(7,'wenzel'),(9,'other')");
$contactPdo->beginTransaction();
try{$capturedSettings=(new App\Tenancy\TenantOfferPdfSettings())->capture($contactPdo,7);}finally{$contactPdo->rollBack();}
orderingAssertSame(Tiers::json($raw),$capturedSettings['freight_matrix_row_spacing_tiers'],'Snapshot capture omitted tiers');
$contactPdo->beginTransaction();
try{$foreignSettings=(new App\Tenancy\TenantOfferPdfSettings())->capture($contactPdo,9);}finally{$contactPdo->rollBack();}
contactRoleAssert(!isset($foreignSettings['freight_matrix_row_spacing_tiers']),'Legacy tiers leaked to other tenant capture');
$out=getenv('WECONNECT_MATRIX_TIERS_OUTPUT');
if($out){
 if(!is_dir($out))mkdir($out,0700,true);
 foreach(['annual','daily'] as $kind)foreach([7,8,24,25,49,50,80] as $count){
  $html=Matrix::html(Data::prepare(freightPdfGrid(4,$count),120),$kind,$tiers);
  $pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','default_font'=>'dejavusans','default_font_size'=>10,'margin_top'=>35,'margin_bottom'=>25,'margin_left'=>20,'margin_right'=>20,'simpleTables'=>true]);
  $pdf->shrink_tables_to_fit=1;$pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML('<h3>Synthetische Frachtmatrix: '.$count.' Datenzeilen ('.$kind.')</h3>'.$html);$pdf->Output($out.'/'.$kind.'-'.$count.'.pdf','F');
 }
}
echo "PASS: configurable inclusive tiers, comma/zero/empty, sorting/duplicates/limits, both templates, table headers/rules unchanged, captured isolation/history and one settings query.\n";
