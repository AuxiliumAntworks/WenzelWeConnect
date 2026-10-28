<?php
declare(strict_types=1);
require __DIR__.'/freight_price_units_pdf_test.php';
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$data=[App\Services\OfferFreightLoadingUnits::DATA=>[
 ['code'=>'EUR_80X60','short_label'=>'HP','name'=>'Halbpalette'],['code'=>'IBC','short_label'=>'IBC','name'=>'IBC Container']],
 'freight_matrix_basis_pallet_type_code'=>'EUR_80X60','freight_matrix_basis_pallet_type_name'=>'Halbpalette'];
$block=freightPdfBlock(120,10,$data);$lines=freightPdfGrid(6,12);
foreach($lines as &$line)$line['customer_matrix_row_label']=$line['pallet_count'].' EUHP';unset($line);
$GLOBALS['unitNativeRows']=['blocks'=>[$block],'freight'=>$lines];
$out=getenv('LOADING_UNITS_PDF_DIR')?:sys_get_temp_dir().'/weconnect-loading-units-pdf';if(!is_dir($out))mkdir($out,0700,true);
foreach(['annual','daily'] as $kind){
 $pdo->prepare('UPDATE offer_templates SET pdf_layout_key=? WHERE id=1')->execute([$kind]);
 $path=$out.'/'.$kind.'-native.pdf';file_put_contents($path,$renderNativePdf());
 $text=[];exec('pdftotext '.escapeshellarg($path).' -',$text,$rc);$text=implode("\n",$text);
 contactRoleAssert($rc===0&&str_contains($text,'Lademittel')&&str_contains($text,'1 HP, IBC')&&str_contains($text,'HP = Halbpalette, IBC = IBC Container'),'Native loading units missing: '.$kind);
 contactRoleAssert(str_contains($text,'1.457,65'),'Native prices changed');
}
$stand['content']['offer_block_instances'][0]=$block;
$stand['content']['offer_freight_matrices'][0]['price_basis']='PAL';
$stand['content']['offer_freight_matrix_rows'][0]['row_label']='1 EUHP';
$guard->calls=0;(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
foreach(['annual','daily'] as $kind){
 $stand['catalogs']['template'][1]['pdf_layout_key']=$kind;
 $html=(new App\Tenancy\TenantOfferPdfMatrices())->render($stand)[1]['html'];
 contactRoleAssert(str_contains($html,'1 HP, IBC')&&str_contains($html,'Legende: HP = Halbpalette, IBC = IBC Container'),'Captured labels missing');
}
contactRoleAssert($guard->calls===0,'Captured labels queried live data');
echo "PASS loading units native and captured: annual/daily, preserved prices, zero captured database reads\n";
