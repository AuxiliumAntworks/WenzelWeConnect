<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Services\OfferFreightPdfDataService as Data;
use App\Views\OfferFreightPdfRenderer as Renderer;

foreach ([1,6,7,8,9,10,12] as $zoneCount) {
    $html = Renderer::html(Data::prepare(freightPdfGrid($zoneCount,2),120));
    $dom = new DOMDocument();$dom->loadHTML($html,LIBXML_NOERROR|LIBXML_NOWARNING);$xpath = new DOMXPath($dom);
    $prices = $xpath->query('//tbody/tr[td/strong]/td[position()>1]');
    orderingAssertSame($zoneCount*2,$prices->length,'Wide matrix lost price cells.');
    foreach ($prices as $price) {
        orderingAssertSame('1.457,65',$price->textContent,'Four-digit price formatting changed.');
        contactRoleAssert(str_contains($price->getAttribute('style'),'white-space:nowrap;overflow-wrap:normal;word-wrap:normal'),'Price cell allows wrapping.');
        orderingAssertSame(0,$price->getElementsByTagName('br')->length,'A line break was inserted in a price.');
        if ($zoneCount===9) {
            contactRoleAssert(str_contains($price->getAttribute('style'),'font-size:8.2pt') && str_contains($price->getAttribute('style'),'padding-left:0.55mm'),'Nine-zone matrix lost its compact type and spacing.');
        }
    }
    $columns = $xpath->query('//colgroup/col');
    orderingAssertSame($zoneCount+1,$columns->length,'Fixed matrix column definitions are missing.');
    if ($zoneCount>=9) { contactRoleAssert(str_contains($columns->item(0)->getAttribute('style'),'width:12.000000%'),'Wide matrix row-label column expanded.'); }
}
echo "offer freight PDF single-line price test passed\n";
