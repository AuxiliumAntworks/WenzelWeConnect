<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_cooperation_pdf_parity_test.php';
$before=hash('sha256',serialize([$offer,$rows]));
$edited=$agreement;
$edited['intro_text']=pdfGenerationTestText('Bearbeitete <b>KV-Einleitung</b> mit Umlauten: Österreich.');
$settings=App\Services\CooperationPdfService::settings($contactPdo,$edited,$offer);
$settings['intro_override_html']=App\Views\OfferContentRenderer::htmlForPdf($edited['intro_text'],$offer,10,null,null,null);
$html=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null).App\Views\CooperationPdfRenderer::signature($edited,$offer);
contactRoleAssert(str_contains($html,'Bearbeitete')&&str_contains($html,'KV-Einleitung')&&!str_contains($html,'Gespeicherte KV-Einleitung.'),'Updated text replaces old intro');
contactRoleAssert(str_contains($html,'Kunde Muster')&&str_contains($html,$agreement['agreement_number']),'Number and signatures preserved');
$pdf=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
contactRoleAssert(str_starts_with($pdf,'%PDF-'),'Edited KV renders through unchanged production renderer');
contactRoleAssert(hash('sha256',serialize([$offer,$rows]))===$before,'Source offer and content unchanged');
echo "Cooperation intro PDF: revised rich text through existing renderer, agreement identity, signatures and source offer preserved.\n";
