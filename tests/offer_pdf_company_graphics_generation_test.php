<?php
declare(strict_types=1);
// Wenzel-PDF-Weg (OfferPdfGenerationService): Grafiken am Ende des Bausteins „Unternehmen“ (Nutzerauftrag 12.11.2026).
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferPdfCompanyGraphics as Graphics;
use App\Services\OfferPdfGenerationService as Generation;

$offer = pdfGenerationTestOffer();
$settings = ['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16];
contactTestSettings(['pdf_font_size_footer'=>'7.5']);
$graphicPdf = new Mpdf\Mpdf(['format'=>[150,30],'margin_left'=>0,'margin_right'=>0,'margin_top'=>0,'margin_bottom'=>0]);
$graphicPdf->WriteHTML('<div style="border:1mm solid #0a7d3b;height:26mm;font-size:14pt">WENZEL-WEG PDF-GRAFIK</div>');
$pdfBytes = $graphicPdf->Output('', 'S');
$svgBytes = Graphics::prepareUpload('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 20"><rect width="100" height="20" fill="#dde"/><text x="4" y="14">WENZEL-WEG SVG</text></svg>', 'logo.svg')['bytes'];
$company = ['central'=>['company_name'=>'Wenzel Logistics GmbH (synthetisch)','street'=>'Teststraße 1','zip'=>'8402','city'=>'Werndorf','country'=>'','phone'=>'','email'=>'office@example.test','website'=>'','uid'=>'','company_register'=>'','court'=>'','legal_notes'=>'','certifications'=>''],'branches'=>[],'baseFontSize'=>9];
$rows = static function (array $graphics) use ($company): array {
    $rows = pdfGenerationTestRows();
    $rows['blocks'][] = pdfDocumentTestBlock('wenzel.contact_placeholder', 'Firmenkontakt', 'contact_placeholder', [], ['id'=>4,'offer_id'=>10,'display_number'=>'3']);
    $rows['_contactPresentation'] = ['company'=>$company + ['graphics'=>$graphics],'persons'=>[],'booking'=>[],'suppressed'=>['company'=>false,'persons'=>true,'booking'=>true],'processorLabel'=>'Innendienst'];
    return $rows;
};
$pages = static function (string $binary): int {
    contactRoleAssert(str_starts_with($binary, '%PDF-'), 'mPDF did not return a PDF binary.');
    return (new Mpdf\Mpdf())->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($binary));
};
$items = [Graphics::item(Graphics::MIME_SVG, 30, $svgBytes), Graphics::item(Graphics::MIME_PDF, 80, $pdfBytes)];
$without = Generation::render($contactPdo, $offer, $rows([]), $settings, null, 104);
$with = Generation::render($contactPdo, $offer, $rows($items), $settings, null, 104);
contactRoleAssert($pages($without) === $pages($with), 'Small graphics changed the page count unexpectedly.');
// Die importierte PDF-Seite wird als eigenes XObject geschrieben (Inhaltsstrom der Grafik ist eingebettet).
contactRoleAssert(substr_count($with, '/Subtype /Form') > substr_count($without, '/Subtype /Form'), 'Graphics were not embedded in the Wenzel PDF.');
if ($path = getenv('COMPANY_GRAPHICS_GENERATION_PDF')) { file_put_contents($path, $with); file_put_contents(preg_replace('/\.pdf$/', '-ohne.pdf', $path), $without); }
echo "Company graphics (Wenzel PDF generation): graphics embedded at block end, unchanged page flow without graphics passed.\n";
