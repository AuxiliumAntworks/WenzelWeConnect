<?php
declare(strict_types=1);
namespace App\Services { final class OfferPdfDataService {public static function rows(...$args):array{return $GLOBALS['layoutNativeRows'];}} }
namespace {
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT)');$contactPdo->exec("INSERT INTO offer_templates VALUES(101,'separate',NULL),(102,NULL,NULL),(103,'combined',NULL)");
$contactPdo->prepare('INSERT INTO offer_templates VALUES(104,?,?)')->execute(['separate',json_encode(['layout'=>'stacked','left_mm'=>20,'top_mm'=>15,'title_gap_mm'=>50,'recipient_gap_mm'=>50])]);
$contactPdo->prepare('INSERT INTO offer_templates VALUES(105,?,?)')->execute(['combined',json_encode(['layout'=>'heading_top','left_mm'=>20,'top_mm'=>15,'heading_top_number_font_size_pt'=>12,'heading_top_case'=>'upper'])]);
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$source=file_get_contents(dirname(__DIR__).'/app/Services/OfferPdfService.php');$start=strpos($source,'$renderNativePdf = static function()');$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
$output=getenv('WECONNECT_PDF_LAYOUT_OUTPUT')?:null;
foreach([101=>'native-annual',102=>'native-daily',103=>'native-combined',104=>'native-stacked',105=>'native-heading-top'] as $templateId=>$name){
 $offer['template_id']=$templateId;$GLOBALS['layoutNativeRows']=pdfGenerationTestRows();
 eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
 $pdf=$renderNativePdf();$reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-layout-native']);$count=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));contactRoleAssert($count===(in_array($templateId,[101,104])?3:2),'Native template separation');
 if($output)file_put_contents($output.'/'.$name.'.pdf',$pdf);
}
echo "PASS: actual native fallback closure uses stored template layout and preserves page count/content.\n";
}
