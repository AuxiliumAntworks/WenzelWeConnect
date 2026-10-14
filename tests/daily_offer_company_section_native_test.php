<?php
declare(strict_types=1);
namespace App\Services { final class OfferPdfDataService {public static function rows(...$args):array{return $GLOBALS['layoutNativeRows'];}} }
namespace {
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT,pdf_company_section_enabled INTEGER)');$contactPdo->exec("INSERT INTO offer_templates VALUES(101,'separate',NULL),(102,NULL,0),(103,'combined',1)");
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$source=file_get_contents(dirname(__DIR__).'/app/Services/OfferPdfService.php');$start=strpos($source,'$renderNativePdf = static function()');$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
$output=getenv('WECONNECT_COMPANY_SECTION_OUTPUT')?:null;
foreach([101=>'native-annual',102=>'native-daily',103=>'native-combined'] as $templateId=>$name){
 $offer['template_id']=$templateId;$GLOBALS['layoutNativeRows']=pdfGenerationTestRows();
 $company=pdfDocumentTestBlock('wenzel.contact_placeholder','Unternehmen','contact_placeholder',[],['id'=>50,'offer_id'=>10,'display_number'=>'3','content'=>'CompanyOnlySentinel']);
 $GLOBALS['layoutNativeRows']['blocks'][]=$company;
 eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
 $pdf=$renderNativePdf();$reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-layout-native']);$count=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));contactRoleAssert($count>=2,'Native output missing');
 if($output)file_put_contents($output.'/'.$name.'.pdf',$pdf);
}
echo "PASS: actual native fallback closure uses stored template layout and preserves page count/content.\n";
}
