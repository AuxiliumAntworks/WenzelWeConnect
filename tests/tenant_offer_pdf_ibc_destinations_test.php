<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_matrices_test.php';
$validation=App\Services\FreightMatrixImportSelection::validate(file_get_contents(__DIR__.'/fixtures/freight_matrix_ibc_destinations.tsv'),'VP');
$destination=$stand;
$destination['content']['offer_freight_matrices'][0]['price_basis']='IBC_DESTINATIONS';
$destination['content']['offer_freight_matrices'][0]['load_unit_code']='IBC';
$destination['content']['offer_freight_matrices'][0]['load_unit_name']='IBC';
$destination['content']['offer_freight_matrix_rows']=$destination['content']['offer_freight_matrix_cells']=[];
foreach($validation['rows'] as $i=>$row){
 $destination['content']['offer_freight_matrix_rows'][]=['id'=>$i+1,'offer_matrix_id'=>3,'row_label'=>$row['label'],'sort_order'=>$i+1];
 foreach($row['prices'] as $column=>$price)$destination['content']['offer_freight_matrix_cells'][]=['offer_matrix_id'=>3,'offer_matrix_row_id'=>$i+1,'zone_no'=>$column,'zone_label'=>$validation['metadata']['destinations'][$column]['label'],'price'=>$price,'currency'=>'EUR'];
}
$html=$renderer->render($destination)[3]['html'];
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
matrixAssert($xp->query('//thead/tr[1]/th')->length===5&&$xp->query('//tbody/tr[td/strong]')->length===10,'Destination PDF dimensions lost');
foreach(['CH-6030','CH-8953','AT-5020','SI-4273','1 IBC','10 IBC','1.369,50','868,45'] as $value)matrixAssert(str_contains($html,$value),'Missing saved value '.$value);
matrixAssert(!str_contains($html,'Zone CH')&&!str_contains($html,'Zone SI')&&!str_contains($html,'Zone AT'),'Invented Zone labels');
matrixAssert($guard->calls===0,'Destination PDF performed live reads');
echo "Destination PDF: 4 saved place headings/10 IBC rows, unchanged totals, no database reads passed\n";
