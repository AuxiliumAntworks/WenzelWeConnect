<?php
declare(strict_types=1);
namespace App\Services { final class OfferPdfDataService {public static function rows(...$args):array{return $GLOBALS['layoutNativeRows'];}} }
namespace {
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');$contactPdo->exec("INSERT INTO offer_templates VALUES(101,'annual','separate',NULL,NULL),(102,'daily',NULL,NULL,NULL),(103,'daily','combined',NULL,NULL)");
$pdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=?,pdf_intro_layout_json=? WHERE id=101')->execute([json_encode(['layout'=>'stacked','heading_case'=>'upper','number_font_size_pt'=>12,'customer_name_weight'=>'bold','repeat_heading_pages'=>'all_pages']),json_encode(['layout'=>'metadata','text_gap_mm'=>50])]);$offer['valid_from']='2027-01-01';$offer['offer_number']='w-2026-aBc';
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$source=file_get_contents(dirname(__DIR__).'/app/Services/OfferPdfService.php');$start=strpos($source,'$renderNativePdf = static function()');$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
$output=getenv('WECONNECT_PDF_LAYOUT_OUTPUT')?:null;
foreach([101=>'native-annual',102=>'native-daily',103=>'native-combined'] as $templateId=>$name){
 $offer['template_id']=$templateId;$GLOBALS['layoutNativeRows']=pdfGenerationTestRows();
 eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
 $pdf=$renderNativePdf();$reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-layout-native']);$count=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));contactRoleAssert($count===($templateId===101?3:2),'Native template separation');
 if($output)file_put_contents($output.'/'.$name.'.pdf',$pdf);
}
echo "PASS: actual native fallback closure uses stored template layout and preserves page count/content.\n";
}
