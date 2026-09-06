<?php
declare(strict_types=1);
require __DIR__.'/support/offer_logistics_pdf_bootstrap.php';
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Views\OfferLogisticsPdfRenderer as Renderer;
use App\Views\OfferContentRenderer as Content;
use App\Services\OfferPdfGenerationService as Generation;

$blocks = logisticsPdfGroups();
$parent = $blocks[0];
$offer = pdfGenerationTestOffer();
$rows = ['freight'=>[freightPdfLine(['customer_matrix_row_label'=>'Matrixgrenze']),freightPdfLine(['block_instance_id'=>999,'net_price'=>9876.54])]];
$empty = Renderer::groupPdfHtml([$parent],$offer,$rows,$parent,102);
contactRoleAssert(str_contains($empty,'Noch keine dem Logistik-Überbaustein zugeordneten Subbausteine'),'Empty group lost its placeholder.');
$child = logisticsPdfBlock(110,'route.destinations','1.1',100,[],['title'=>'Größe <A> & B']);
$emptyChild = Renderer::groupPdfHtml([$parent,$child],$offer,$rows,$parent,102);
contactRoleAssert(str_contains($emptyChild,'1.1 Größe &lt;A&gt; &amp; B') && str_contains($emptyChild,'Keine ausgabefähigen Daten hinterlegt.'),'Empty child or escaped numbered title missing.');

foreach (['none'=>0,'before'=>1,'after'=>1,'before_after'=>2] as $mode=>$outerBreaks) {
    $flow = logisticsPdfBlock(110,'route.destinations','1.1',100,['page_break_mode'=>$mode],[
        'title'=>'Manueller Umbruch','content'=>pdfGenerationTestText('Grüße davor {pdf_pagebreak} Åland danach'),
    ]);
    $html = Renderer::groupPdfHtml([$parent,$flow],$offer,$rows,$parent,102);
    orderingAssertSame(1+$outerBreaks,substr_count($html,Content::pageBreakHtml()),'Child before/inside/after page flow changed: '.$mode);
    orderingAssertSame(1,substr_count($html,'1.1 Manueller Umbruch'),'Title repeated after an internal page break.');
    contactRoleAssert(strpos($html,'Grüße davor')<strpos($html,'Åland danach'),'Internal break lost adjacent text.');
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    orderingAssertSame(0,$xpath->query('//div[@class="logistics-services-section"]//comment()[contains(.,"WENZEL_PDF_PAGEBREAK")]')->length,'Page break remained inside a section wrapper.');
    foreach ($xpath->query('//div[@class="logistics-services-section"]') as $section) {
        contactRoleAssert(str_contains($section->getAttribute('style'),'page-break-inside:auto'),'Split sections cannot break freely.');
    }
}

$matrixData = ['text_align'=>'right','post_content'=>pdfGenerationTestText('Text danach')];
$matrix = logisticsPdfBlock(120,'freight.table','1.2',100,$matrixData,['content'=>pdfGenerationTestText('Text davor')]);
$matrixHtml = Renderer::childPdfHtml($matrix,$matrixData,$offer,$rows,102);
contactRoleAssert(strpos($matrixHtml,'Text davor')<strpos($matrixHtml,'Matrixgrenze') && strpos($matrixHtml,'Matrixgrenze')<strpos($matrixHtml,'Text danach'),'Matrix composition order changed.');
contactRoleAssert(substr_count($matrixHtml,'text-align:right')>=2,'Matrix free-text alignment changed.');
contactRoleAssert(str_contains($matrixHtml,'1.457,65') && !str_contains($matrixHtml,'9.876,54'),'Matrix output lost block scope or selected prices.');

// The passed actor must reach both content fields in both child branches,
// including fallback contact assignment and its audit entry.
$GLOBALS['pdfGenerationActor'] = 104;
foreach (['route.destinations','freight.table'] as $code) foreach (['content','post_content'] as $field) {
    $contactPdo->beginTransaction();
    try {
        $data = $field==='post_content' ? ['post_content'=>pdfGenerationTestText('{wenzel.signatur.innendienst}')] : [];
        $signature = logisticsPdfBlock(110,$code,'1.1',100,$data,$field==='content' ? ['content'=>pdfGenerationTestText('{wenzel.signatur.innendienst}')] : []);
        $html = Renderer::groupPdfHtml([$parent,$signature],$offer,$rows,$parent,102);
        contactRoleAssert(str_contains($html,'Author signature'),'Child signature fallback was lost: '.$code.'/'.$field);
        $audit = $contactPdo->query('SELECT user_id,entity_id,event_type FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
        orderingAssertSame(['user_id'=>102,'entity_id'=>'10','event_type'=>'offer.processor.auto_assigned'],$audit,'Signature fallback used ambient actor: '.$code.'/'.$field);
        orderingAssertSame([1],array_column(contactAssignmentRows(10),'contact_id'),'Signature fallback assigned another contact.');
    } finally { $contactPdo->rollBack(); }
}

$spot = logisticsPdfSpot();
foreach (['freight.table'=>'freight_table','warehouse.logistics'=>'warehouse_logistics','sea.freight'=>'sea_freight'] as $code=>$kind) {
    $heavy = logisticsPdfBlock(120,$code,'1.2',100,[],['config_json'=>['editor'=>$kind]]);
    $heavyHtml = Renderer::groupPdfHtml([$parent,$heavy],$offer,$rows,$parent,102);
    contactRoleAssert(str_contains($heavyHtml,'class="logistics-services-section" style="margin:0 0 7mm 0;page-break-inside:auto;"'),'Table-heavy child is held in one indivisible section: '.$kind);
}
$spotBlocks = [$parent,$spot];
$spotHtml = Renderer::groupPdfHtml($spotBlocks,$offer,[],$parent,102);
for ($i=1; $i<=100; $i++) {
    orderingAssertSame(1,substr_count($spotHtml,sprintf('Position %03d Grüße',$i)),'Large Spot table lost or duplicated a position.');
}
contactRoleAssert(str_contains($spotHtml,'class="logistics-services-section" style="margin:0 0 7mm 0;page-break-inside:auto;"'),'Large Spot table is held in one indivisible section.');
$pdf = Generation::render($contactPdo,$offer,['blocks'=>$spotBlocks,'freight'=>[]],['font_family'=>'dejavusans'],null,102);
contactRoleAssert(str_starts_with($pdf,'%PDF-'),'Large Spot document did not compile.');
$reader = new Mpdf\Mpdf();
$pageCount = $reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));
contactRoleAssert($pageCount>=4,'Large Spot table no longer spans multiple readable pages.');
echo "offer logistics PDF renderer test passed\n";
