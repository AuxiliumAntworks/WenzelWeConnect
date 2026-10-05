<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
$stand['pdf_settings']['values']['pdf_toc_enabled']='1';
$blocks=[
 pdfDocumentTestBlock('cover.customer','Deckblatt','free_text'),
 pdfDocumentTestBlock('intro.signature','Einleitung','free_text'),
 pdfDocumentTestBlock('custom.text','Übersicht & Details','free_text'),
 pdfDocumentTestBlock('custom.text2','übersicht & details','free_text'),
 pdfDocumentTestBlock('custom.table','Tabelle','table',['table_headers'=>['Spalte'],'table_rows'=>[['Inhalt']]]),
 pdfDocumentTestBlock('custom.empty','Leere Tabelle','table'),
 pdfDocumentTestBlock('custom.empty-scale','Leere Staffel','scale'),
 pdfDocumentTestBlock('custom.scale','Staffel','scale',['scale_headers'=>['Menge','Preis'],'scale_rows'=>[['label'=>'1','price'=>'5']]]),
];
$blocks[]=pdfDocumentTestBlock('custom.text3','','free_text');
$blocks[count($blocks)-1]['block_code']='';
$candidates=[];
foreach($blocks as $block){
 $data=App\Services\OfferBlockDataService::effectiveInstanceData($block);
 $candidates[]=['block'=>$block,'data'=>$data,'has_structured'=>App\Views\OfferBlockRenderer::structuredHtml($block,$data)!==''];
}
$expected=App\Views\OfferPdfDocumentRenderer::tocHtml(App\Services\OfferPdfDocumentService::tocEntries($blocks));
$service=new App\Tenancy\TenantOfferPdfToc();$before=$contactPdo->queryCount;
$actual=$service->render($stand,$candidates);
contactRoleAssert($actual===$expected,'TOC eligibility/order/deduplication differs from existing path');
contactRoleAssert(substr_count($actual,'Übersicht &amp; Details')===1&&!str_contains($actual,'Leere Staffel')&&!str_contains($actual,'Deckblatt'),'Unexpected TOC entries');
contactRoleAssert($service->render($stand,[])==='','Empty TOC creates a page');
$stand['pdf_settings']['values']['pdf_toc_enabled']='0';contactRoleAssert($service->render($stand,$candidates)==='','Disabled TOC rendered');
contactRoleAssert($service->render($other,$candidates)==='','Other tenant inherited Wenzel TOC');
contactRoleAssert($contactPdo->queryCount===$before,'TOC made live queries');
echo "PASS TOC: old eligibility/title/order/deduplication, empty/off/foreign settings, zero live reads.\n";
