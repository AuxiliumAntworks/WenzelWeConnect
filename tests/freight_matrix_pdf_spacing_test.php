<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
use App\Services\FreightMatrixPdfSpacingService as Spacing;
use App\Services\OfferFreightPdfDataService as Data;
use App\Views\OfferFreightPdfRenderer as Matrix;
use App\Views\OfferPdfDocumentRenderer as Document;

foreach ([['0',0.0],['0,35',0.35],['10',10.0],['-1',0.5],['11',0.5],['1e999',0.5],['bad',0.5],[[],0.5]] as [$raw,$expected]) orderingAssertSame($expected,Spacing::normalize($raw),'Numeric safety');
contactTestSettings(['pdf_freight_matrix_row_padding_mm'=>'1',Spacing::KEY=>'0,5']);
$beforeRead=$contactPdo->queryCount;
orderingAssertSame(0.5,Spacing::read($contactPdo,7,true),'Stored comma value');
orderingAssertSame(1,$contactPdo->queryCount-$beforeRead,'Spacing setting must use one bounded query per document');
$settings=['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16];
$css=Document::styles($settings);
contactRoleAssert(str_contains($css,'table.data.freight-matrix-large tbody td { padding-top:0.50mm; padding-bottom:0.50mm; }'),'Large matrix CSS');
$stand=['tenant_id'=>7,'offer_id'=>10,'content'=>['offer'=>['id'=>10,'tenant_id'=>7,'customer_id'=>10]],'parties'=>['recipient'=>['id'=>10,'name'=>'Synthetic']], 'design'=>['tenant_id'=>7,'values'=>App\Tenancy\TenantDesignCatalog::defaults()]];
$old=(new App\Tenancy\TenantOfferPdfLayout())->build($stand)['css'];
contactRoleAssert(!str_contains($old,'freight-matrix-large tbody'),'Historical snapshot changed');
$stand['pdf_settings']=['tenant_id'=>7,'source'=>'tenant_design','freight_matrix_large_row_padding_mm'=>0.35];
$queries=$contactPdo->queryCount;
$new=(new App\Tenancy\TenantOfferPdfLayout())->build($stand)['css'];
orderingAssertSame($queries,$contactPdo->queryCount,'Captured layout queried live data');
contactRoleAssert(str_contains($new,'padding-top:0.35mm; padding-bottom:0.35mm;'),'Captured spacing ignored');
$bad=$stand;$bad['pdf_settings']['tenant_id']=8;
try {Spacing::captured($bad);throw new RuntimeException('Foreign settings accepted');} catch(DomainException) {}
foreach(['annual','daily'] as $kind)foreach([0,1,10,11,27,80] as $count){
 $prepared=Data::prepare(freightPdfGrid(4,$count),120);
 $html=Matrix::html($prepared,$kind);
 orderingAssertSame($count>10,str_contains($html,'freight-matrix-large'),'Threshold '.$kind.'/'.$count);
 if($count>0){$dom=new DOMDocument();$dom->loadHTML($html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);orderingAssertSame($count,$xp->query('//tbody/tr[td/strong]')->length,'Data row loss');}
}
// Both rendering paths count each individual displayed matrix, never the document total.
$prepared=Data::prepare(freightPdfGrid(4,6),120);
$prepared['groups']=array_merge($prepared['groups'],$prepared['groups']);
contactRoleAssert(!str_contains(Matrix::html($prepared,'daily'),'freight-matrix-large'),'Separate small matrices were combined');
$matrixStand=$stand;
$matrixStand['content']+=['offer_block_instances'=>[['id'=>120,'offer_id'=>10,'data_json'=>'{}']],
 'offer_freight_matrices'=>[['id'=>1,'offer_id'=>10,'tenant_id'=>7,'block_instance_id'=>120,'price_basis'=>'KG','currency'=>'EUR']],
 'offer_freight_matrix_rows'=>[], 'offer_freight_matrix_cells'=>[]];
for($r=1;$r<=11;$r++){
 $matrixStand['content']['offer_freight_matrix_rows'][]=['id'=>$r,'offer_matrix_id'=>1,'row_label'=>'Gewicht '.$r,'sort_order'=>$r];
 for($z=1;$z<=4;$z++)$matrixStand['content']['offer_freight_matrix_cells'][]=['offer_matrix_id'=>1,'offer_matrix_row_id'=>$r,'zone_no'=>$z,'zone_label'=>'Zone '.$z,'price'=>1457.65,'currency'=>'EUR'];
}
$queries=$contactPdo->queryCount;
$capturedMatrices=(new App\Tenancy\TenantOfferPdfMatrices())->render($matrixStand);
orderingAssertSame($queries,$contactPdo->queryCount,'Captured matrices queried live data');
contactRoleAssert(str_contains($capturedMatrices[1]['html'],'freight-matrix-large'),'Captured matrix threshold missing');
orderingAssertSame(44,substr_count($capturedMatrices[1]['html'],'1.457,65'),'Captured prices lost');
// Render genuine mPDF comparisons from identical data, including wrapping and pagination.
$out=getenv('WECONNECT_MATRIX_SPACING_OUTPUT');
if($out){
 if(!is_dir($out))mkdir($out,0700,true);
 $oldCss=preg_replace('~table\.data\.freight-matrix-large tbody td \{[^}]*\}~','',$css);
 foreach([10,11,27,80] as $count)foreach(['before'=>$oldCss,'after'=>$css] as $mode=>$style){
  $html=Matrix::html(Data::prepare(freightPdfGrid(4,$count),120),'annual');
  $pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','default_font'=>'dejavusans','default_font_size'=>10,'margin_top'=>35,'margin_bottom'=>25,'margin_left'=>20,'margin_right'=>20,'simpleTables'=>true]);
  $pdf->shrink_tables_to_fit=1;$pdf->WriteHTML($style,Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML('<h3>Synthetische Frachtmatrix: '.$count.' Datenzeilen</h3>'.$html);$pdf->Output($out.'/'.$count.'-'.$mode.'.pdf','F');
 }
}
contactTestSettings(['pdf_freight_matrix_row_padding_mm'=>'0.2',Spacing::KEY=>'0.5']);
contactRoleAssert(str_contains(Document::styles($settings),'padding-top:0.20mm; padding-bottom:0.20mm;'),'Compact setting enlarged an already tighter matrix');
echo "PASS: thresholds 0/1/10/11/27/80, both template kinds, data preservation, numeric bounds, historical snapshots, tenant identity, captured render without queries, configured padding and smaller existing spacing.\n";
