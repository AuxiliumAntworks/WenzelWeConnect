<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferPdfDataService as Data;
use App\Services\OfferPdfGenerationService as Generation;
use App\Views\OfferPdfDocumentRenderer as Renderer;
use App\Views\OfferContentRenderer as Content;

$offer = pdfGenerationTestOffer();
$rows = pdfGenerationTestRows();
$settings = ['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16];
contactTestSettings(['pdf_font_size_footer'=>'7.5']);
$body = Renderer::bodyHtml($offer,$rows,$settings,104);
foreach (['cover-combined','Halle Süd','Grüße aus Österreich','Dąbek &amp; Åström','1 Leistungen','2 Konditionen','EUR 100,00'] as $text) {
    contactRoleAssert(str_contains($body,$text),'Document body lost expected content: '.$text);
}
orderingAssertSame(1,substr_count($body,Content::pageBreakHtml()),'Combined intro no longer shares the cover page.');
$separate = Renderer::bodyHtml($offer,pdfGenerationTestRows('before_after'),$settings,104);
contactRoleAssert(str_contains($separate,'cover-bottom') && !str_contains($separate,'class="cover-combined"'),'Separate intro lost the historical cover layout.');
orderingAssertSame(2,substr_count($separate,Content::pageBreakHtml()),'Separate intro did not retain both page boundaries.');
contactTestSettings(['pdf_toc_enabled'=>'1','pdf_font_size_footer'=>'7.5']);
$withToc = Renderer::bodyHtml($offer,$rows,$settings,104);
contactRoleAssert(str_contains($withToc,'Inhaltsverzeichnis'),'Enabled TOC disappeared.');
orderingAssertSame(2,substr_count($withToc,Content::pageBreakHtml()),'TOC did not get its own page.');

$cooperationSettings = ['document_label'=>'Kooperationsvereinbarung','document_number'=>'KV-TEST','reference_offer_number'=>'W-2026-123','intro_override_html'=>'<p>Individuelle Vereinbarung</p>']+$settings;
$cooperation = Renderer::bodyHtml($offer,$rows,$cooperationSettings,104);
contactRoleAssert(str_contains($cooperation,'Kooperationsvereinbarung KV-TEST') && str_contains($cooperation,'Referenz-Angebot:'),'Cooperation identification changed.');
contactRoleAssert(str_contains($cooperation,'Individuelle Vereinbarung') && !str_contains($cooperation,'Grüße aus Österreich'),'Intro override was duplicated or ignored.');
$empty = Renderer::bodyHtml($offer,['blocks'=>[],'freight'=>[]],$cooperationSettings,104);
contactRoleAssert(str_contains($empty,'Noch keine Bausteine geladen.') && str_contains($empty,'Individuelle Vereinbarung'),'Empty document lost its placeholder or standalone intro override.');

$appendix=Data::loadSecuringHtml($contactPdo,['show_load_securing'=>1,'load_securing_mode'=>'custom','load_securing_requirements'=>'Kantenschutz']+$offer);
$document=Renderer::documentHtml(Renderer::styles($settings),$body,$appendix,'<p>Abschließende Signatur</p>');
contactRoleAssert(strpos($document,'Kantenschutz')>strpos($document,'EUR 100,00') && strpos($document,'Abschließende Signatur')>strpos($document,'Kantenschutz'),'Appendix and signature order changed.');
contactRoleAssert(str_ends_with($document,'</body></html>'),'Document wrapper is incomplete.');

// Compile real PDFs, including the previously broken deferred-template failure.
contactTestSettings(['pdf_font_size_footer'=>'7.5']);
$pageCount = static function(string $binary): int {
    contactRoleAssert(str_starts_with($binary,'%PDF-'),'mPDF did not return a PDF binary.');
    $reader = new Mpdf\Mpdf();
    return $reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($binary));
};
orderingAssertSame(2,$pageCount(Generation::render($contactPdo,$offer,$rows,$settings,null,104)),'Combined document page count changed.');
orderingAssertSame(3,$pageCount(Generation::render($contactPdo,$offer,pdfGenerationTestRows('before_after'),$settings,null,104)),'Separate-intro page count changed.');
$invalid = tempnam(sys_get_temp_dir(),'weconnect-invalid-letterhead-');
try {
    file_put_contents($invalid,'Not a PDF');
    orderingAssertSame(2,$pageCount(Generation::render($contactPdo,$offer,$rows,$settings,$invalid,104)),'Unreadable letterhead prevented the intended background-free PDF.');
} finally { unlink($invalid); }
echo "offer PDF generation renderer test passed\n";
