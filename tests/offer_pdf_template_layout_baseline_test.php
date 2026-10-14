<?php
declare(strict_types=1);
require __DIR__.'/offer_service_groups_pdf_test.php';
$baseline=\App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,[],102);
foreach([['template_id'=>101,'pdf_layout_key'=>'annual'],['template_id'=>102,'pdf_layout_key'=>'daily']] as $profile){
 $rendered=\App\Views\OfferPdfDocumentRenderer::bodyHtml(array_replace($offer,$profile),$rows,[],102);
 orderingAssertSame($baseline,$rendered,'Initial PDF profile changes existing block layout/content.');
}
echo "PASS: annual and daily PDF templates render byte-identical existing block layouts and all content.\n";
