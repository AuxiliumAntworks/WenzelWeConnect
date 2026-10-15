<?php
declare(strict_types=1);
namespace App\Services { final class OfferPdfDataService {public static function rows(...$args):array{return $GLOBALS['layoutNativeRows'];}} }
namespace {
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
$cover=['layout'=>'heading_top','left_mm'=>20,'top_mm'=>15,'heading_top_case'=>'upper','heading_top_number_font_size_pt'=>12,'repeat_heading_pages'=>'all_pages','metadata_line_style'=>'01'];
$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?,?,?)')->execute([105,'daily','combined',json_encode($cover),null]);
$offer['template_id']=105;$offer['offer_number']='wel26-00682';$offer['title']='Test Vorlagen';
$GLOBALS['layoutNativeRows']=pdfGenerationTestRows();
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$source=file_get_contents(dirname(__DIR__).'/app/Services/OfferPdfService.php');
$start=strpos($source,'$renderNativePdf = static function()');
$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
$pdf=$renderNativePdf();
$output=getenv('WECONNECT_DAILY_REPEAT_OUTPUT') ?: sys_get_temp_dir().'/weconnect-daily-repeat';
if(!is_dir($output))mkdir($output,0700,true);
file_put_contents($output.'/daily-native-lines.pdf',$pdf);
echo "PASS: daily native fallback PDF generated.\n";
}
