<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Views\FreightMatrixPdfHeaders as Headers;
function headerCheck(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$zones=[4=>['label'=>'bis 3 kg'],9=>['label'=>'bis 31,5 kg'],12=>['label'=>'Rückholer · bis 31,5 kg']];
headerCheck(Headers::weightColumns($zones)===[4=>"\nZone bis\n3 kg",9=>"\nZone bis\n31,5 kg",12=>"Rückholer\nZone bis\n31,5 kg"],'Weight/collection lines or zone keys changed.');
headerCheck(Headers::weightColumns([['label'=>'Zone bis 5 kg']])===["Zone bis\n5 kg"],'No-collection headings contain an empty extra line.');
headerCheck(Headers::weightColumns([['label'=>'Zone 1'],['label'=>'Wien']])===null,'Other headings reformatted.');
headerCheck(Headers::weightColumns([['label'=>'bis 3 kg'],['label'=>'<script>']])===null,'Mixed headers partially reformatted.');
headerCheck(Headers::rowLabel('Land',Headers::weightColumns($zones))==="\n\nLand",'Row heading did not align with weight line.');
require __DIR__.'/tenant_offer_pdf_country_parcel_test.php';
$heads=$xp->query('//thead/tr[1]/th[position()>1]');
headerCheck($heads->length===8,'Missing price headers.');
foreach($heads as $index=>$head){
    headerCheck($head->getElementsByTagName('br')->length===2,'Headers do not share three lines.');
    headerCheck(str_contains($head->getAttribute('class'),'pdf-table-numeric')&&str_contains($head->getAttribute('style'),'text-align:right;'),'Header alignment changed.');
    headerCheck(!str_contains($head->textContent,'·'),'Separator remained in PDF header.');
    headerCheck(str_starts_with(ltrim($head->textContent),$index===7?'Rückholer':'Zone bis'),'Collection label is not in its own first line.');
}
if($dir=getenv('MATRIX_PDF_VISUAL_DIR')){
    if(!is_dir($dir))mkdir($dir,0770,true);
    $fontFamily='DejaVu Sans';$fontSizeBase=9;$settings=[];$marginLeft=$marginRight=15;$freightMatrixRowPadding=2;$signatureTextFontSize=9;
    ob_start();require dirname(__DIR__).'/app/Views/offers/pdf/styles.php';$css=ob_get_clean();
    $pdf=new Mpdf\Mpdf(['tempDir'=>$dir,'format'=>'A4']);
    $pdf->WriteHTML($css,\Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->WriteHTML($html);
    $pdf->Output($dir.'/matrix.pdf','F');
}
echo "Weight PDF headers: equal three-line headers, optional collection line, exact weights, numeric alignment, non-weight preservation and tenant renderer passed\n";
