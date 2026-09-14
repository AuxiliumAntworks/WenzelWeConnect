<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferPdfGenerationService as Generation;

final class PdfWriterRecorder
{
    public int $page = 1;
    public array $events = [];
    public function __construct(public string $failure = '') {}
    public function WriteHTML(string $html, int $mode): void {
        if ($this->failure === 'write') { throw new RuntimeException('Write failed'); }
        $this->events[] = ['html',$html,$mode];
    }
    public function AddPage(): void { $this->page++; $this->events[]=['page']; }
    public function Output(string $name, string $mode): string {
        if ($this->failure === 'output') { throw new RuntimeException('Output failed'); }
        $this->events[] = ['output',$name,$mode];
        return '%PDF-fixture';
    }
}

$writer = new PdfWriterRecorder();
$html = '<html><head><style>.test{color:red}</style></head><body><p>Dąbek &amp; Åström</p><pagebreak /><p>Grüße</p></body></html>';
orderingAssertSame('%PDF-fixture', Generation::writeHtmlSafely($writer,$html), 'Writer lost the binary result.');
orderingAssertSame([
    ['html','.test{color:red}',Mpdf\HTMLParserMode::HEADER_CSS],
    ['html',"<p>Dąbek &amp; Åström</p>\n",Mpdf\HTMLParserMode::HTML_BODY],
    ['page'],['html',"\n<p>Grüße</p>",Mpdf\HTMLParserMode::HTML_BODY],['output','','S'],
], $writer->events, 'CSS, content boundaries, Unicode or output mode changed.');
$writer = new PdfWriterRecorder();
Generation::writeHtmlSafely($writer,'<p>Offer</p>',static function() use($writer):void{$writer->events[]=['map-append'];});
orderingAssertSame(['map-append'],$writer->events[count($writer->events)-2],'Map pages must be appended before the final PDF output.');
$writer = new PdfWriterRecorder();
Generation::writeHtmlSegmented($writer,'');
orderingAssertSame([['html','<p></p>',Mpdf\HTMLParserMode::HTML_BODY]], $writer->events, 'Empty document fallback changed.');
$writer = new PdfWriterRecorder();
Generation::writeHtmlSegmented($writer,'<pagebreak /><p>First</p>');
orderingAssertSame(1,$writer->page,'Leading marker produced an empty first page.');

// The application error handler must survive both mPDF writing and output failures.
$outer = static fn(int $severity,string $message): bool => true;
set_error_handler($outer);
try {
    foreach (['write','output',''] as $failure) {
        $thrown = false;
        try { Generation::writeHtmlSafely(new PdfWriterRecorder($failure),'<p>Content</p>'); }
        catch (RuntimeException $e) { $thrown = true; orderingAssertSame(ucfirst($failure).' failed',$e->getMessage(),'Writer replaced the original error.'); }
        orderingAssertSame($failure !== '',$thrown,'Writer swallowed an mPDF exception.');
        $installed = set_error_handler(static fn()=>false);
        restore_error_handler();
        orderingAssertSame($outer,$installed,'Writer did not restore the prior error handler.');
    }
} finally { restore_error_handler(); }

contactTestSettings([]);
orderingAssertSame(false,App\Services\OfferPdfSettingsService::debugLoggingEnabled(),'PDF debug logging became enabled by default.');
contactTestSettings(['pdf_debug_logging_enabled'=>'1']);
orderingAssertSame(true,App\Services\OfferPdfSettingsService::debugLoggingEnabled(),'PDF debug setting was ignored.');
echo "offer PDF generation service test passed\n";
