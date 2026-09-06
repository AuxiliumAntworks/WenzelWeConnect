<?php
declare(strict_types=1);
require __DIR__.'/support/offer_logistics_pdf_bootstrap.php';

use App\Services\OfferLogisticsContextService as Context;
use App\Services\OfferPdfDocumentService as Document;
use App\Views\OfferPdfDocumentRenderer as Renderer;

$blocks = logisticsPdfGroups();
orderingAssertSame([110],array_column(Context::pdfChildren($blocks,$blocks[0]),'id'),'Northern group collected foreign children.');
orderingAssertSame([210],array_column(Context::pdfChildren($blocks,$blocks[2]),'id'),'Southern group collected foreign children.');
orderingAssertSame([110=>true,210=>true],Document::groupedChildIdsForPdf($blocks),'Grouped children would be duplicated or standalone block swallowed.');
$html = Renderer::bodyHtml(pdfGenerationTestOffer(),['blocks'=>$blocks,'freight'=>[]],[],104);
foreach (['1.1 Ziel Nord','2.1 Ziel Süd','3 Eigenständiger Hinweis','Empfänger Nord','Empfänger Süd','Schlussbemerkung außerhalb'] as $text) {
    orderingAssertSame(1,substr_count($html,$text),'Missing or duplicated document content: '.$text);
}
contactRoleAssert(strpos($html,'1.1 Ziel Nord')<strpos($html,'2.1 Ziel Süd') && strpos($html,'2.1 Ziel Süd')<strpos($html,'3 Eigenständiger Hinweis'),'Document order differs from numbering.');

// A numbered standalone block must not be absorbed despite an old parent ID.
$stale = logisticsPdfBlock(115,'route.destinations','4',100);
orderingAssertSame([110],array_column(Context::pdfChildren([...$blocks,$stale],$blocks[0]),'id'),'Stale parent ID swallowed a main-numbered block.');
contactRoleAssert(!isset(Document::groupedChildIdsForPdf([...$blocks,$stale])[115]),'Main-numbered block would be hidden from the document.');

// Saved legacy lists still work if the parent is not in the supplied rows.
$legacy = logisticsPdfBlock(900,'logistics.services','1',0,['logistics_child_ids'=>[110]]);
orderingAssertSame([110],array_column(Context::pdfChildren([$blocks[1],$blocks[3]],$legacy),'id'),'Historical explicit child selection changed.');
orderingAssertSame([110,210],array_column(Context::pdfChildren([$blocks[1],$blocks[3]]),'id'),'Parentless historical selection changed.');

// Warehouse snapshots with a missing parent are recovered by their number.
$warehouse = logisticsPdfBlock(220,'warehouse.logistics','1.2',0);
$foreignWarehouse = logisticsPdfBlock(230,'warehouse.logistics','2.2',200);
$withWarehouse = [...$blocks,$warehouse,$foreignWarehouse];
orderingAssertSame([110,220],array_column(Context::pdfChildren($withWarehouse,$blocks[0]),'id'),'Warehouse number fallback missing or foreign warehouse included.');
orderingAssertSame([210,230],array_column(Context::pdfChildren($withWarehouse,$blocks[2]),'id'),'Warehouse was duplicated or assigned to the wrong group.');
orderingAssertSame([],Context::pdfChildren([$blocks[0],$blocks[2]],$blocks[0]),'Empty group acquired children from another parent.');
orderingAssertSame([],Document::groupedChildIdsForPdf([]),'Empty document has grouped IDs.');
$contacts = [
    logisticsPdfBlock(400,'wenzel.contact_group','4'),
    logisticsPdfBlock(410,'wenzel.contact_placeholder','4.1',400),
    logisticsPdfBlock(420,'wenzel.contact_persons_placeholder','4.2',400),
    logisticsPdfBlock(500,'wenzel.contact_group','5'),
    logisticsPdfBlock(510,'wenzel.booking_contact_placeholder','5.1',500),
    logisticsPdfBlock(520,'wenzel.contact_placeholder','6',500),
];
orderingAssertSame([110=>true,210=>true,410=>true,420=>true,510=>true],Document::groupedChildIdsForPdf([...$blocks,...$contacts]),'Contact grouping lost children or swallowed a main-numbered contact.');
echo "offer logistics PDF context test passed\n";
