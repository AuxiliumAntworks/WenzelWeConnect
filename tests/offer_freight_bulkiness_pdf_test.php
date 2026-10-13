<?php
declare(strict_types=1);
namespace App\Services {
    final class OfferPdfDataService { public static function rows(...$args): array { return $GLOBALS['bulkNativeRows']; } }
}
namespace {
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
use App\Pdf\SimplePdf;
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;
$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$block=freightPdfBlock();$bulkJson='[{"kg":"1750","unit":"ldm"},{"kg":"333.5","unit":"cbm"}]';
$freightRows=freightPdfGrid(5,21);
foreach($freightRows as &$row)$row['bulkiness_rules_json']=$bulkJson;unset($row);
$GLOBALS['bulkNativeRows']=['blocks'=>[$block],'freight'=>$freightRows];
$source=file_get_contents(__DIR__.'/../app/Services/OfferPdfService.php');
$start=strpos($source,'$renderNativePdf = static function()');$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
$prepared=App\Services\OfferFreightPdfDataService::prepare($freightRows,120);
$html=App\Views\OfferFreightPdfRenderer::html($prepared);
contactRoleAssert(strpos($html,'Sperrigkeit')>strpos($html,'</table>'),'Sperrigkeit not below matrix');
$out=getenv('BULKINESS_PDF_DIR')?:sys_get_temp_dir().'/bulkiness-pdf';if(!is_dir($out))mkdir($out,0700,true);
file_put_contents($out.'/native.pdf',$renderNativePdf());
require_once dirname(__DIR__).'/vendor/autoload.php';
$mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'dejavusans','default_font_size'=>10]);
$css=App\Views\OfferPdfDocumentRenderer::styles(['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16]);
$mpdf->WriteHTML('<style>'.$css.'</style>'.$html);
$mpdf->Output($out.'/mpdf.pdf','F');
foreach(['native','mpdf'] as $kind){$lines=[];exec('pdftotext '.escapeshellarg($out.'/'.$kind.'.pdf').' -',$lines,$code);$text=implode("\n",$lines);contactRoleAssert($code===0&&str_contains($text,'Sperrigkeit')&&str_contains($text,'1.750 kg je ldm')&&str_contains($text,'333,5 kg je cbm'),'PDF text missing: '.$kind);}
echo "Bulkiness real native closure and mPDF: 21-row matrix, both information rows below matrix passed\n";
}
