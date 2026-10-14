<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_matrices_test.php';
$validation=App\Services\FreightMatrixImportSelection::validate(file_get_contents(__DIR__.'/fixtures/freight_matrix_country_parcel.tsv'),'PP');
$country=$stand;
$country['content']['offer_freight_matrices'][0]['price_basis']='PARCEL_COUNTRIES';
$country['content']['offer_freight_matrices'][0]['parcel_country_layout']=json_encode($validation['metadata']['parcel_country_layout'],JSON_THROW_ON_ERROR);
$country['content']['offer_freight_matrix_rows']=$country['content']['offer_freight_matrix_cells']=[];
foreach($validation['rows'] as $i=>$row){
 $country['content']['offer_freight_matrix_rows'][]=['id'=>$i+1,'offer_matrix_id'=>3,'row_label'=>$row['label'],'sort_order'=>$i+1];
 foreach($row['prices'] as $column=>$price)if($price!==null)$country['content']['offer_freight_matrix_cells'][]=['offer_matrix_id'=>3,'offer_matrix_row_id'=>$i+1,'zone_no'=>$column,'zone_label'=>$validation['metadata']['parcel_country_layout']['columns'][$column]['label'],'price'=>$price,'currency'=>'EUR'];
}
$html=$renderer->render($country)[3]['html'];
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
matrixAssert($xp->query('//thead/tr[1]/th')->length===9&&$xp->query('//tbody/tr[td/strong]')->length===34,'Country PDF dimensions lost');
matrixAssert($xp->query('//tbody/tr[td/strong]/td[contains(text(),"€")]')->length===263,'Country PDF price count lost');
matrixAssert(str_contains($html,'Rückholer')&&str_contains($html,'Inselzuschlag (PLZ-Liste auf Anfrage)')&&str_contains($html,'Zone bis<br>'),'Country PDF labels lost');
matrixAssert(strpos($html,'Österreich')<strpos($html,'Belgien'),'Country PDF order lost');
$country['content']['offer_freight_matrix_cells']=array_values(array_filter($country['content']['offer_freight_matrix_cells'],static fn($cell)=>$cell['zone_no']!==8));
$noReturns=$renderer->render($country)[3]['html'];
matrixAssert(str_contains($noReturns,'Rückholer'),'Unavailable return column lost');
matrixAssert($guard->calls===0,'Country PDF performed live reads');
echo "Country PDF: 34 countries, 263 prices, immutable metadata, no-return column, note and no database reads passed\n";
