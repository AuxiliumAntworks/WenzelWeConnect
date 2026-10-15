<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
$legacy=file_get_contents($root.'/public/index.php');
$service=file_get_contents($root.'/app/Services/OfferDocumentService.php');
$view=file_get_contents($root.'/app/Views/offers/documents.php');
foreach([$controller,$legacy,$service,$view] as $source){if(!is_string($source)){throw new RuntimeException('offer document structure source unavailable');}}
foreach(['wenzel_offer_documents_dispatch','wenzel_offer_source_mail_attach_dispatch','wenzel_offer_source_mail_download_dispatch'] as $dispatcher){if(str_contains($legacy,'function '.$dispatcher)){throw new RuntimeException('legacy offer document dispatcher remains: '.$dispatcher);}}
foreach(['page()','attachSourceMail()','downloadSourceMail()','downloadLeadDocument()','deleteRelatedDocument()'] as $call){if(!str_contains($controller,'->'.$call)){throw new RuntimeException('offer document controller call missing: '.$call);}}
if(!str_contains($service,'final class OfferDocumentService')||!str_contains($service,'hash_file(\'sha256\'')||!str_contains($view,'page_start(\'Dokumente zum Angebot\'')){throw new RuntimeException('offer document service/view split incomplete');}
if(substr_count($view,'class="wc-card uk-margin-top"')!==2||substr_count($view,'class="wc-table-wrap"')!==2||substr_count($view,'class="wc-table"')!==2||!str_contains($view,'class="wc-actionbar"')){throw new RuntimeException('offer document spacing must use canonical design-system card and table components');}
if(str_contains($view,'w-table-card')||str_contains($view,'class="w-actionbar"')){throw new RuntimeException('offer document view must not mix legacy spacing components with design-system components');}
foreach([
    'App\\Core\\DatabaseSchema::cachedHasColumn($pdo,\'customer_documents\',\'offer_id\')',
    'WHERE d.offer_id=:offer_id',
    '$relatedCustomerDocuments',
] as $relatedDocumentInvariant){
    if(!str_contains($service,$relatedDocumentInvariant)){throw new RuntimeException('related customer document lookup missing: '.$relatedDocumentInvariant);}
}
foreach([
    'Weitere Dokumente zum Angebot',
    'Direkt zugeordnete Dokumente und Dateien aus verknüpften Leads in einer gemeinsamen Liste.',
    'Ui::filePicker(\'documents[]\', \'offerDocumentFiles\', true',
    'name="return_to_offer"',
    'Outlook für Mac:',
    'die Mail zuerst in den Finder ziehen',
    '/system/documents/show?id=',
    '/system/documents/pdf?id=',
    '/system/documents/download?id=',
] as $relatedDocumentFeature){
    if(!str_contains($view,$relatedDocumentFeature)){throw new RuntimeException('related customer document UI missing: '.$relatedDocumentFeature);}
}
if(!str_contains($service,'o.customer_id')||!str_contains($view,'Auth::can(\'customers.edit\')')){
    throw new RuntimeException('offer document upload is missing customer ownership or permission context');
}
$customerDocumentController=file_get_contents($root.'/app/Http/Controller/CustomerDocumentController.php');
if(!is_string($customerDocumentController)
    ||!str_contains($customerDocumentController,'\'/system/offers/documents?id=\'.$offerId.\'&documents_uploaded=\'')
    ||!str_contains($customerDocumentController,'\'/system/offers/documents?id=\'.$offerId.\'&document_upload_error=\'')){
    throw new RuntimeException('offer document upload does not return to the offer document page');
}
foreach([
    'App\\Core\\DatabaseSchema::cachedTableExists($pdo,\'lead_documents\')',
    'INNER JOIN leads l ON l.id=d.lead_id',
    'WHERE l.offer_id=:offer_id',
    '$relatedLeadDocuments',
    'd.id=:document_id AND l.offer_id=:offer_id',
] as $relatedLeadDocumentInvariant){
    if(!str_contains($service,$relatedLeadDocumentInvariant)){throw new RuntimeException('related lead document lookup missing: '.$relatedLeadDocumentInvariant);}
}
foreach([
    '$relatedDocuments',
    '[\'_document_source\']=\'customer_document\'',
    '[\'_document_source\']=\'lead_document\'',
    'usort($relatedDocuments',
] as $mergedDocumentInvariant){
    if(!str_contains($service,$mergedDocumentInvariant)){throw new RuntimeException('merged related document lookup missing: '.$mergedDocumentInvariant);}
}
foreach([
    '/system/offers/lead-document-download?offer_id=',
    '/system/leads/show?id=',
    '/system/offers/related-document-delete',
    'document_source',
    'Auth::can(\'offers.edit\')',
] as $relatedLeadDocumentFeature){
    if(!str_contains($view,$relatedLeadDocumentFeature)){throw new RuntimeException('related lead document UI missing: '.$relatedLeadDocumentFeature);}
}
$routes=file_get_contents(getenv('TENANT_OFFER_RELATED_DOCUMENT_DELETE_ROUTES_PATH') ?: (getenv('TENANT_OFFER_LEAD_DOCUMENT_ROUTES_PATH') ?: $root.'/app/Http/routes.php'));
if(!is_string($routes)||!str_contains($routes,'->get(\'/system/offers/lead-document-download\', [\\App\\Http\\Controller\\TenantOfferLeadDocumentController::class, \'download\'], \'offers.view\', tenantReady: true)')){
    throw new RuntimeException('offer lead document download route missing or insufficiently protected');
}
if(!str_contains($routes,'->post(\'/system/offers/related-document-delete\', [\\App\\Http\\Controller\\TenantOfferRelatedDocumentDeleteController::class, \'delete\'], \'offers.edit\', tenantReady: true)')){
    throw new RuntimeException('offer related document delete route missing or insufficiently protected');
}
foreach([
    'Auth::requirePermission(\'offers.edit\')',
    'csrf_check()',
    'WHERE d.id=:document_id AND l.offer_id=:offer_id',
    'WHERE id=:document_id AND offer_id=:offer_id',
    'Audit::log(\'offer.related_document.deleted\'',
] as $deleteInvariant){
    if(!str_contains($service,$deleteInvariant)){throw new RuntimeException('related document deletion invariant missing: '.$deleteInvariant);}
}
echo 'offer documents new structure test passed
';
