<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_matrices_test.php';
$complete=($argv[1]??'')==='complete';
$expectedRows=$complete?14:7;
$validation=App\Services\FreightMatrixImportSelection::validate(file_get_contents(__DIR__.'/fixtures/freight_matrix_pallet_toll'.($complete?'_complete':'').'.tsv'),'FP');
$toll=$stand;
$toll['content']['offer']['template_id']=1;
$toll['content']['offer_freight_matrices'][0]['price_basis']='PALLET_TOLL';
$toll['content']['offer_freight_matrix_rows']=$toll['content']['offer_freight_matrix_cells']=[];
$group=['tariff_basis'=>'PALLET_TOLL','title'=>'Fracht / Maut','zones'=>[],'rows'=>[],'cells'=>[]];
foreach($validation['rows'] as $i=>$row){
    $toll['content']['offer_freight_matrix_rows'][]=['id'=>$i+1,'offer_matrix_id'=>3,'row_label'=>$row['label'],'sort_order'=>$i+1];
    $group['rows'][$i+1]=['label'=>$row['label']];
    foreach($row['prices'] as $column=>$price){
        $label=App\Services\FreightMatrixPalletToll::COLUMNS[$column];
        $toll['content']['offer_freight_matrix_cells'][]=['offer_matrix_id'=>3,'offer_matrix_row_id'=>$i+1,'zone_no'=>$column,'zone_label'=>$label,'price'=>$price,'currency'=>'EUR'];
        $group['zones'][$column]=['id'=>$column,'label'=>$label];
        $group['cells'][$i+1][$column]=['price'=>$price,'currency'=>'EUR'];
    }
}
$out=getenv('PALLET_TOLL_PDF_DIR');
foreach(['PALLET_TOLL','custom',''] as $storedType) foreach(['annual','daily'] as $kind){
    $toll['content']['offer_freight_matrices'][0]['price_basis']=$storedType;
    $toll['content']['offer_freight_matrices'][0]['parcel_country_layout']=json_encode(['version'=>3,'kind'=>'pallet_toll','components'=>App\Services\FreightMatrixPalletToll::COLUMNS,'price_basis'=>'FP']);
    $toll['catalogs']['template'][1]['pdf_layout_key']=$kind;
    $html=$renderer->render($toll)[3]['html'];
    if($complete) { foreach(['Komplettladung','115,56','87,27'] as $value) matrixAssert(str_contains($html,$value),'Full source PDF missing '.$value); }
    $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
    matrixAssert($xp->query('//thead/tr[1]/th')->length===4 && $xp->query('//tbody/tr[td/strong]')->length===$expectedRows,'Four columns/seven rows missing.');
    foreach(['Fracht','Maut Inl.','Gesamt','21,84','51,77','64,36'] as $value)matrixAssert(str_contains($html,$value),'Missing value '.$value);
    matrixAssert(!str_contains($html,'Zone Fracht')&&!str_contains($html,'21,83')&&!str_contains($html,'51,78'),'Incorrect label/total.');
    matrixAssert($xp->query('//thead/tr[1]/th[contains(@class,"pdf-table-numeric")]')->length===3,'Price headers not numeric.');
    matrixAssert($xp->query('//tbody/tr[td/strong]/td[4]/strong')->length===$expectedRows,'Totals not emphasized.');
    if($out){
        if(!is_dir($out))mkdir($out,0700,true);
        $mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','format'=>'A4','margin_left'=>15,'margin_right'=>15,'margin_top'=>15,'margin_bottom'=>15]);
        // The real matrix renderer is embedded in the established PDF table style.
        $mpdf->WriteHTML('<style>body{font-family:dejavusans;font-size:10pt}table.data{border-collapse:collapse;width:100%}table.data td,table.data th{padding:1.5mm}.muted{color:#666}.pdf-table-numeric{text-align:right}</style>');
        $mpdf->WriteHTML($html);$mpdf->Output($out.'/'.$kind.'.pdf','F');
    }
}
// Identical labels alone are not evidence of this matrix type.
unset($toll['content']['offer_freight_matrices'][0]['parcel_country_layout']);
$toll['content']['offer_freight_matrices'][0]['price_basis']='custom';
$plain=$renderer->render($toll)[3]['html'];
matrixAssert(!str_contains($plain,'Gesamt') && str_contains($plain,'Zone Fracht'),'Unmarked custom matrix was reinterpreted.');
matrixAssert($guard->calls===0,'Renderer read live data.');
$broken=$group;unset($broken['cells'][1][2]);
try{App\Services\FreightMatrixPalletToll::group($broken);throw new LogicException('Incomplete total silently accepted');}catch(DomainException){}
if($out){$pdf=new App\Pdf\SimplePdf(15,15,20,20,'Helvetica');App\Views\PalletTollSimplePdfRenderer::render($pdf,$group,508);file_put_contents($out.'/simple.pdf',$pdf->output());}
echo "Pallet toll PDF ($expectedRows rows): annual/daily snapshot paths, exact totals, aligned headings, incomplete-source rejection and no live reads passed\n";
