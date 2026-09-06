<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';

use App\Views\OfferContentRenderer as Content;

$offer=textTestOffer(1);
textTestGlobal('custom','Plain global');
orderingAssertSame('',Content::htmlForPdf('  ',$offer,1,null,null,104),'Empty HTML content triggered rendering.');
orderingAssertSame('',Content::plainForPdf('  ',$offer,1,104),'Empty plain content triggered rendering.');
foreach (Content::pageBreakPlaceholders() as $placeholder) {
    // Preserve the existing sequential replacement: double-brace page-break
    // aliases leave the outer braces around the marker (unlike text variables).
    $double = str_starts_with($placeholder, '{{');
    $before = $double ? 'Before{' : 'Before';
    $after = $double ? '}After' : 'After';
    orderingAssertSame($before.Content::pageBreakToken().$after,Content::markPageBreakPlaceholders('Before'.$placeholder.'After'),'Page-break alias marking changed: '.$placeholder);
    orderingAssertSame($before."\n\n".$after,Content::removePageBreakTokensFromPlain('Before'.$placeholder.'After'),'Plain page-break alias cleanup changed: '.$placeholder);
}
$marker=Content::pageBreakHtml();
foreach (['<pagebreak>','<pagebreak />','<div class="pagebreak"></div>',"<div style='page-break-before:always'></div>",'<p><!--WENZEL_PDF_PAGEBREAK--></p>'] as $legacy) {
    orderingAssertSame('Before'.$marker.'After',Content::normalizePageBreakHtml('Before'.$legacy.'After'),'Legacy page-break markup was not normalized.');
}
orderingAssertSame('Before'.$marker.'After',Content::normalizePageBreakHtml('Before'.$marker.$marker.'After'),'Adjacent breaks were not collapsed.');
$paragraph='<p class="kept">Before<br>'.Content::pageBreakToken().'<br>After</p>';
orderingAssertSame('<p class="kept">Before</p>'.$marker.'<p class="kept">After</p>',Content::applyPageBreakTokensToHtml($paragraph),'Paragraph break lost attributes or neighboring text.');
orderingAssertSame('Before'.$marker.'After',Content::applyPageBreakTokensToHtml('Before'.Content::pageBreakToken().'After'),'Standalone token consumed adjacent text.');
$wrapped=Content::wrapHtmlBlock('<p>Before</p>'.$marker.'<p>After</p>','section "quoted"','text-align:left');
contactRoleAssert(substr_count($wrapped,'class="section &quot;quoted&quot;"')===2 && substr_count($wrapped,'style="text-align:left"')===2,'Segment wrappers lost escaping or repeated styling.');
contactRoleAssert(str_contains($wrapped,'</div>'.$marker.'<div'),'Page-break marker remained inside its outer block wrapper.');
orderingAssertSame('',Content::wrapHtmlBlock(' ','empty'),'Empty wrapper emitted markup.');
orderingAssertSame('<p>Only body</p>',Content::extractHtmlBody('<html><head><style>.x{color:red}</style></head><body><p>Only body</p></body></html>'),'HTML body extraction changed.');
orderingAssertSame(".a{a:b}\n.c{c:d}",Content::extractHtmlCss('<style>.a{a:b}</style><style>.c{c:d}</style>'),'CSS extraction lost order or separator.');

$document=['blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'Hello {customer.name}: Before {pdf_pagebreak} After {custom}']],
    ['type'=>'paragraph','data'=>['text'=>'{wenzel.signatur.aussendienst}']],
    ['type'=>'paragraph','data'=>['text'=>'Unknown {not.known}']],
]];
$json=json_encode($document,JSON_THROW_ON_ERROR);
$html=Content::htmlForPdf($json,$offer,1,null,null,104);
contactRoleAssert(strpos($html,'Before')<strpos($html,'<!--WENZEL_PDF_PAGEBREAK-->') && strpos($html,'<!--WENZEL_PDF_PAGEBREAK-->')<strpos($html,'After'),'Rendered page break changed surrounding text order.');
contactRoleAssert(str_contains($html,'Sales signature') && str_contains($html,'offer-signature-role') && str_contains($html,'Plain global') && str_contains($html,'{not.known}'),'Renderer lost hidden-role signature, global value or unknown placeholder.');
contactRoleAssert(!str_contains($html,'__WENZEL_SIGNATURE') && !str_contains($html,'__WENZEL_PDF_PAGEBREAK__') && !str_contains($html,'<pagebreak'),'Internal tokens or legacy break tags leaked into PDF content.');
$dom=new DOMDocument();
contactRoleAssert($dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING),'Rendered content is not parseable HTML.');
contactRoleAssert(str_contains($dom->textContent,'Muster & Partner'),'Rendered customer name lost its ampersand.');
$plain=Content::plainForPdf($json,$offer,1,104);
contactRoleAssert(str_contains($plain,'Before') && str_contains($plain,'After') && str_contains($plain,'Sales signature') && !str_contains($plain,'pdf_pagebreak') && !str_contains($plain,'__WENZEL_'),'Plain pipeline lost content or left internal tokens.');
foreach (['{wenzel.signature.sales}','{{wenzel_signatur_aussendienst}}','{wenzel.signatur.aussendienst}'] as $alias) {
    $content=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$alias]]]],JSON_THROW_ON_ERROR);
    $aliasHtml=Content::htmlForPdf($content,$offer,1,4.0,12.0,104);
    contactRoleAssert(str_contains($aliasHtml,'Sales signature') && str_contains($aliasHtml,'offer-signature-role'),'Signature alias no longer embeds its HTML: '.$alias);
}
orderingAssertSame("Muster & Partner\n\nAfter",Content::plainForPdf('{customer.name}{seitenumbruch}After',$offer,1,104),'Plain legacy content did not use the same variables/break rules.');

// Exercise the unchanged mPDF boundary with the new normalization/segmentation
// methods. Only the external PDF writer is replaced by an event recorder.
$mpdf=new class {
    public int $page=1;
    public array $events=[];
    public function WriteHTML(string $html,int $mode): void { $this->events[]=['html',$html,$mode]; }
    public function AddPage(): void { $this->page++;$this->events[]=['page']; }
};
\App\Services\OfferPdfGenerationService::writeHtmlSegmented($mpdf,'<html><head><style>.x{color:red}</style></head><body><p>Before</p><pagebreak /><p>After</p></body></html>');
orderingAssertSame([['html','.x{color:red}',Mpdf\HTMLParserMode::HEADER_CSS],['html',"<p>Before</p>\n",Mpdf\HTMLParserMode::HTML_BODY],['page'],['html',"\n<p>After</p>",Mpdf\HTMLParserMode::HTML_BODY]],$mpdf->events,'mPDF boundary lost CSS, exact segment content or AddPage ordering.');
$mpdf->events=[];
\App\Services\OfferPdfGenerationService::writeHtmlSegmented($mpdf,'');
orderingAssertSame([['html','<p></p>',Mpdf\HTMLParserMode::HTML_BODY]],$mpdf->events,'Empty PDF body fallback changed.');
echo "offer content renderer test passed\n";
