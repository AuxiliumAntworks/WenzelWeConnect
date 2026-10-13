<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_matrices_test.php';
$validation=App\Services\FreightMatrixImportSelection::validate(file_get_contents(__DIR__.'/fixtures/freight_matrix_pallet_tiers.tsv'),'VP');
$destination=$stand;
$destination['content']['offer_freight_matrices'][0]['price_basis']='EUP';
$destination['content']['offer_freight_matrices'][0]['load_unit_code']='EUP';
$destination['content']['offer_freight_matrices'][0]['load_unit_name']='EUP';
$destination['content']['offer_freight_matrix_rows']=$destination['content']['offer_freight_matrix_cells']=[];
foreach($validation['rows'] as $i=>$row){
 $destination['content']['offer_freight_matrix_rows'][]=['id'=>$i+1,'offer_matrix_id'=>3,'row_label'=>$row['label'],'sort_order'=>$i+1];
 foreach($row['prices'] as $column=>$price)$destination['content']['offer_freight_matrix_cells'][]=['offer_matrix_id'=>3,'offer_matrix_row_id'=>$i+1,'zone_no'=>$column,'zone_label'=>$validation['metadata']['zone_labels'][$column],'price'=>$price,'currency'=>'EUR'];
}
$html=$renderer->render($destination)[3]['html'];
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
matrixAssert($xp->query('//thead/tr[1]/th')->length===7&&$xp->query('//tbody/tr[td/strong]')->length===9,'Destination PDF dimensions lost');
foreach(['Graz','Vorarlberg','1 Pal.','bis 3 Pal.','bis 30 Pal.','Komplettladung','1.139,89','72,07'] as $value)matrixAssert(str_contains($html,$value),'Missing saved value '.$value);

matrixAssert($guard->calls===0,'Destination PDF performed live reads');
echo "Pallet tiers PDF: 6 saved place headings/9 tiers, unchanged totals, no database reads passed\n";
