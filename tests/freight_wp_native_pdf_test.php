<?php
declare(strict_types=1);
namespace App\Services {
    // Replace only the outer loader; all matrix preparation and native rendering are real.
    final class OfferPdfDataService { public static function rows(...$args): array { return $GLOBALS['wpNativeRows']; } }
}
namespace {
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
use App\Pdf\SimplePdf;
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;
$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$block=freightPdfBlock();
$GLOBALS['wpNativeRows']=['blocks'=>[$block],'freight'=>[freightPdfLine(['row_label'=>'WP','pallet_count'=>0])]];
$source=file_get_contents(__DIR__.'/../app/Services/OfferPdfService.php');
$start=strpos($source,'$renderNativePdf = static function()');
$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung', $start);
eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
foreach ([[$block]] as $blocks) {
 $GLOBALS['wpNativeRows']['blocks']=$blocks;
 $bytes=$renderNativePdf();
 contactRoleAssert(str_starts_with($bytes,'%PDF-'),'Native matrix did not render.');
 $path=tempnam(sys_get_temp_dir(),'wp-native-');file_put_contents($path,$bytes);
 try {
  $command='pdftotext '.escapeshellarg($path).' -';
  exec($command,$lines,$code);$text=implode("\n",$lines);unset($lines);
  contactRoleAssert($code===0 && str_contains($text,'WP'),'Historical native WP row disappeared.');
  contactRoleAssert(!str_contains($text,'weitere Paletten'),'Native automatic legend returned.');
 } finally { unlink($path); }
}
echo "freight WP native PDF: matrix path preserves rows without automatic legend\n";
}
