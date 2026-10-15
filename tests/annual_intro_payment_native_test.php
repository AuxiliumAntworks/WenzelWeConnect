<?php
declare(strict_types=1);
namespace App\Services { final class OfferPdfDataService {public static function rows(...$args):array{return $GLOBALS['layoutNativeRows'];}} }
namespace {
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');$contactPdo->exec("INSERT INTO offer_templates VALUES(101,'separate',NULL,NULL),(102,NULL,NULL,NULL),(103,'combined',NULL,NULL)");
$pdo->query("ALTER TABLE offer_templates ADD pdf_layout_key TEXT");$pdo->exec("UPDATE offer_templates SET pdf_layout_key='annual' WHERE id=101");
$pdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=?,pdf_intro_layout_json=? WHERE id=101')->execute([json_encode(['layout'=>'stacked']),json_encode(['layout'=>'metadata','text_gap_mm'=>50,'contact_layout'=>'grouped','date_contact_gap_mm'=>6,'title_display'=>'hide','sales_contact_display'=>'hide','text_divider'=>'line','payment_terms_position'=>'right'])]);$offer['valid_from']='2027-01-01';$pdo->exec("UPDATE wenzel_contacts SET mobile='+43 664 0000000' WHERE id=2");
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$source=file_get_contents(dirname(__DIR__).'/app/Services/OfferPdfService.php');$start=strpos($source,'$renderNativePdf = static function()');$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
$output=getenv('WECONNECT_PDF_LAYOUT_OUTPUT')?:null;if($output&&!is_dir($output))mkdir($output,0700,true);
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf) VALUES(10,2,'sales',1)");
$pdo->exec('DELETE FROM offer_block_instances WHERE offer_id=10');logisticsTestBlock(4500,'freight.spot',[],0,10);$pdo->exec('UPDATE offer_block_instances SET block_id=45 WHERE id=4500');$pdo->exec("UPDATE customers SET invoice_cycle='7' WHERE id=10");
foreach([101=>'grouped-native-full',102=>'native-daily',103=>'native-combined'] as $templateId=>$name){
 $offer['template_id']=$templateId;$GLOBALS['layoutNativeRows']=pdfGenerationTestRows();
 eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
 $pdf=$renderNativePdf();if($templateId===101)contactRoleAssert(str_contains($pdf,'Zahlungsbedingungen')&&str_contains($pdf,'alle 7 Tage'),'Native annual payment cycle missing for daily blocks');$reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-layout-native']);$count=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));contactRoleAssert($count===($templateId===101?3:2),'Native template separation');
 if($output)file_put_contents($output.'/'.$name.'.pdf',$pdf);
}
echo "PASS: actual native fallback closure uses stored template layout and preserves page count/content.\n";
}
