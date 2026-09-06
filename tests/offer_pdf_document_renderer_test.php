<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_document_bootstrap.php';

use App\Services\OfferPdfDocumentService as Document;
use App\Views\OfferPdfDocumentRenderer as Renderer;

$offer = pdfDocumentTestOffer(['customer_name'=>'Dąbek & Åström <Test>']);
contactTestSettings(['pdf_font_size_footer'=>'8,25','pdf_footer_accent_color'=>'#123456']);
$html = Renderer::footerHtml($offer);
contactRoleAssert(str_contains($html,'font-size:8.25pt') && str_contains($html,'solid #123456;'), 'Footer ignored PDF typography or accent settings.');
contactRoleAssert(str_contains($html,'Dąbek &amp; Åström &lt;Test&gt;'), 'Footer did not escape customer data while preserving UTF-8.');
contactRoleAssert(str_contains($html,'Seite {PAGENO} von {nbpg}'), 'mPDF page tokens were altered.');
orderingAssertSame(Document::footerLeftText($offer), Renderer::footerPlainLeft($offer), 'Native PDF footer and HTML footer use different source text.');
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
orderingAssertSame(2, $xpath->query('//td')->length, 'Footer no longer has two columns.');
contactRoleAssert(str_contains($xpath->query('//td')->item(0)->textContent, 'Dąbek & Åström <Test>'), 'Visible footer text was corrupted.');
contactTestSettings(['pdf_footer_accent_color'=>'" onmouseover="alert(1)']);
$html = Renderer::footerHtml($offer);
$dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
orderingAssertSame(0, (new DOMXPath($dom))->query('//*[@onmouseover]')->length, 'Footer accent escaped its HTML attribute.');

contactTestSettings(['pdf_footer_enabled'=>'0']);
orderingAssertSame('', Renderer::footerHtml($offer), 'Disabled HTML footer remained visible.');
orderingAssertSame('', Renderer::footerPlainLeft($offer), 'Disabled native footer remained visible.');
orderingAssertSame('', Renderer::tocHtml([]), 'Empty TOC produced markup.');
$entries = ['1 Übermaße & Zuschläge', '1.1 Dąbek <Åström>'];
$toc = Renderer::tocHtml($entries);
$dom->loadHTML('<?xml encoding="UTF-8">'.$toc, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
orderingAssertSame(2, $xpath->query('//tr')->length, 'TOC entry count changed.');
foreach ($entries as $index=>$entry) {
    orderingAssertSame($entry, $xpath->query('//td[@class="offer-toc-title"]')->item($index)->textContent, 'TOC lost visible text, order or escaping.');
    orderingAssertSame(($index+1).'.', $xpath->query('//td[@class="offer-toc-no"]')->item($index)->textContent, 'TOC counter changed.');
}
contactRoleAssert(str_contains($toc,'Die nachfolgenden Inhalte beginnen auf der nächsten Seite.'), 'TOC continuation note changed.');
echo "offer PDF document renderer test passed\n";
