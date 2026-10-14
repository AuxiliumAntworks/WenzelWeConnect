<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$source=App\Services\FreightMatrixImportSelection::validate(file_get_contents(__DIR__.'/fixtures/freight_matrix_country_parcel.tsv'),'PP');
$group=['country'=>'','country_scope'=>'','pallet'=>'','pallet_code'=>'','weight'=>'','pallet_height'=>'','title'=>'Paketpreise','tariff_basis'=>'PARCEL_COUNTRIES','parcel_country_layout'=>json_encode($source['metadata']['parcel_country_layout'],JSON_THROW_ON_ERROR),'zones'=>[],'rows'=>[],'cells'=>[]];
foreach($source['metadata']['parcel_country_layout']['columns'] as $no=>$col)$group['zones'][$no]=['id'=>$no,'label'=>$col['label'],'sort'=>$no];
foreach($source['rows'] as $id=>$row){$group['rows'][$id]=['id'=>$id,'label'=>$row['label'],'sort'=>$id];foreach($row['prices'] as $no=>$value)if($value!==null)$group['cells'][$id][$no]=['price'=>$value];}
$pdf=new App\Pdf\SimplePdf(15,15,20,20,'Helvetica');
App\Views\ParcelCountrySimplePdfRenderer::render($pdf,$group,595.28-30*72/25.4);
$bytes=$pdf->output();
if(!str_starts_with($bytes,'%PDF-')||!str_contains($bytes,'Inselzuschlag \\(PLZ-Liste auf Anfrage\\)'))throw new RuntimeException('Native country PDF lost note/output');
if($path=getenv('PARCEL_NATIVE_PDF'))file_put_contents($path,$bytes);
echo "Country native PDF: actual renderer and on-request note passed\n";
