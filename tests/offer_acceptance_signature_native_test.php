<?php
declare(strict_types=1);
namespace App\Services { final class OfferPdfDataService {public static function rows(...$args):array{return $GLOBALS['acceptanceRows'];}} }
namespace {
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
require __DIR__.'/support/offer_acceptance_contact_fixture.php';
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$pdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
$pdo->exec("INSERT INTO offer_templates VALUES(101,'annual','separate',NULL,NULL),(102,'daily','combined',NULL,NULL)");
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$source=file_get_contents(dirname(__DIR__).'/app/Services/OfferPdfService.php');
$start=strpos($source,'$renderNativePdf = static function()');
$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
$out=getenv('WECONNECT_ACCEPTANCE_OUTPUT') ?: sys_get_temp_dir().'/weconnect-acceptance-test';
if(!is_dir($out))mkdir($out,0700,true);
foreach([101=>'annual',102=>'daily'] as $template=>$name){
    $offer['template_id']=$template;
    $GLOBALS['acceptanceRows']=App\Services\OfferPdfPresentationService::prepareRows($pdo,acceptanceContactRows(),10);
    eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
    $pdf=$renderNativePdf();
    contactRoleAssert(substr_count($pdf,'(Unterschrift)')===2 && substr_count($pdf,'(Ort)')===2 && substr_count($pdf,'(Datum)')===2,'Actual native offer output omitted or duplicated signature fields.');
    file_put_contents($out.'/offer-native-'.$name.'.pdf',$pdf);

}
echo "PASS: actual annual/daily native offer generation with optional signature block.\n";
}
