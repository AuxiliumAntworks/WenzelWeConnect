<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
$legacy=file_get_contents($root.'/public/index.php');
$service=file_get_contents($root.'/app/Services/OfferDocumentService.php');
$view=file_get_contents($root.'/app/Views/offers/documents.php');
foreach([$controller,$legacy,$service,$view] as $source){if(!is_string($source)){throw new RuntimeException('offer document structure source unavailable');}}
foreach(['wenzel_offer_documents_dispatch','wenzel_offer_source_mail_attach_dispatch','wenzel_offer_source_mail_download_dispatch'] as $dispatcher){if(str_contains($legacy,'function '.$dispatcher)){throw new RuntimeException('legacy offer document dispatcher remains: '.$dispatcher);}}
foreach(['page()','attachSourceMail()','downloadSourceMail()'] as $call){if(!str_contains($controller,'->'.$call)){throw new RuntimeException('offer document controller call missing: '.$call);}}
if(!str_contains($service,'final class OfferDocumentService')||!str_contains($service,"hash_file('sha256'")||!str_contains($view,"page_start('Dokumente zum Angebot'")){throw new RuntimeException('offer document service/view split incomplete');}
if(substr_count($view,'class="wc-card uk-margin-top"')!==2||substr_count($view,'class="wc-table-wrap"')!==2||substr_count($view,'class="wc-table"')!==2||!str_contains($view,'class="wc-actionbar"')){throw new RuntimeException('offer document spacing must use canonical design-system card and table components');}
if(str_contains($view,'w-table-card')||str_contains($view,'class="w-actionbar"')){throw new RuntimeException('offer document view must not mix legacy spacing components with design-system components');}
foreach([
    "db_has_column(\$pdo,'customer_documents','offer_id')",
    'WHERE d.offer_id=:offer_id',
    '$relatedCustomerDocuments',
] as $relatedDocumentInvariant){
    if(!str_contains($service,$relatedDocumentInvariant)){throw new RuntimeException('related customer document lookup missing: '.$relatedDocumentInvariant);}
}
foreach([
    'Dokumente aus Leads → Dokumente',
    'Erstellte Anschreiben und Uploads mit Bezug auf dieses Angebot.',
    '/admin/documents/show?id=',
    '/admin/documents/pdf?id=',
    '/admin/documents/download?id=',
] as $relatedDocumentFeature){
    if(!str_contains($view,$relatedDocumentFeature)){throw new RuntimeException('related customer document UI missing: '.$relatedDocumentFeature);}
}
echo "offer documents new structure test passed\n";
