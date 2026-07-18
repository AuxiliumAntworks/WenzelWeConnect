<?php

use App\Http\Controller\StructureCheckController;
use App\Http\Controller\CustomerController;
use App\Http\Controller\CustomerContactController;
use App\Http\Controller\CustomerAddressController;
use App\Http\Controller\DashboardGreetingController;
use App\Http\Controller\RouteDistanceController;
use App\Http\Controller\DesignPatternController;
use App\Http\Controller\DesignSettingsController;
use App\Http\Controller\DesignSystemController;
use App\Http\Controller\LeadController;
use App\Http\Controller\LeadLookupController;
use App\Http\Controller\LeadMailInboxController;
use App\Http\Controller\LeadOutlookInboxController;
use App\Http\Controller\LeadStatusController;
use App\Http\Controller\OfferBlockTemplateController;
use App\Http\Controller\OfferController;
use App\Http\Controller\ReferenceDataToolsController;
use App\Http\Controller\RevenueController;
use App\Http\Controller\SignatureSettingsController;
use App\Http\Controller\TenderController;
use App\Http\Controller\UserSignatureController;
use App\Http\Router;

$router = new Router();

$router->get('/admin/tools/structure-check', [StructureCheckController::class, 'show']);
$router->get('/admin/customers', [CustomerController::class, 'index']);
$router->get('/admin/customers/show', [CustomerController::class, 'show']);
$router->get('/admin/customers/edit', [CustomerController::class, 'edit']);
$router->post('/admin/customers/edit', [CustomerController::class, 'edit']);
$router->get('/admin/customer-contacts', [CustomerContactController::class, 'index']);
$router->post('/admin/customer-contacts', [CustomerContactController::class, 'index']);
$router->get('/admin/customer-contacts/search', [CustomerContactController::class, 'search']);
$router->get('/admin/customer-contact/edit', [CustomerContactController::class, 'edit']);
$router->post('/admin/customer-contact/edit', [CustomerContactController::class, 'edit']);
$router->post('/admin/customer-contact/delete', [CustomerContactController::class, 'delete']);
$router->get('/admin/customer-addresses', [CustomerAddressController::class, 'index']);
$router->get('/admin/customer-addresses/search', [CustomerAddressController::class, 'search']);
$router->get('/admin/settings/dashboard-greetings', [DashboardGreetingController::class, 'index']);
$router->post('/admin/settings/dashboard-greetings', [DashboardGreetingController::class, 'index']);
$router->get('/admin/settings/design-patterns', [DesignPatternController::class, 'show']);
$router->get('/admin/settings/design', [DesignSettingsController::class, 'index']);
$router->post('/admin/settings/design', [DesignSettingsController::class, 'index']);
$router->get('/admin/settings/design-system', [DesignSystemController::class, 'show']);
$router->post('/admin/settings/design-system/spacing', [DesignSystemController::class, 'saveSpacing']);
$router->get('/admin/settings/block-templates', [OfferBlockTemplateController::class, 'index']);
$router->post('/admin/settings/block-templates', [OfferBlockTemplateController::class, 'index']);
$router->get('/admin/offers/block-templates', [OfferBlockTemplateController::class, 'index']);
$router->post('/admin/offers/block-templates', [OfferBlockTemplateController::class, 'index']);
$router->get('/admin/settings/lead-statuses', [LeadStatusController::class, 'index']);
$router->post('/admin/settings/lead-statuses', [LeadStatusController::class, 'index']);
$router->get('/admin/settings/signatures', [SignatureSettingsController::class, 'index']);
$router->post('/admin/settings/signatures', [SignatureSettingsController::class, 'index']);
$router->get('/admin/signature', [UserSignatureController::class, 'index']);
$router->post('/admin/signature', [UserSignatureController::class, 'index']);
$router->get('/admin/tools/fuel-table', [ReferenceDataToolsController::class, 'fuelTable']);
$router->get('/admin/tools/exchange-rates', [ReferenceDataToolsController::class, 'exchangeRates']);
$router->get('/admin/tools/route-distance', [RouteDistanceController::class, 'show']);
$router->get('/admin/tools/route-distance/address-search', [RouteDistanceController::class, 'addressSearch']);
$router->post('/admin/tools/route-distance/calculate', [RouteDistanceController::class, 'calculate']);
$router->post('/admin/tools/route-distance/save', [RouteDistanceController::class, 'save']);
$router->post('/admin/tools/route-distance/delete', [RouteDistanceController::class, 'delete']);
$router->get('/admin/leads', [LeadController::class, 'index']);
$router->get('/admin/leads/calendar', [LeadController::class, 'calendar']);
$router->get('/admin/leads/create', [LeadController::class, 'create']);
$router->post('/admin/leads/create', [LeadController::class, 'create']);
$router->get('/admin/leads/edit', [LeadController::class, 'edit']);
$router->post('/admin/leads/edit', [LeadController::class, 'edit']);
$router->get('/admin/leads/show', [LeadController::class, 'show']);
$router->post('/admin/leads/show', [LeadController::class, 'show']);
$router->post('/admin/leads/entry-create', [LeadController::class, 'entryCreate']);
$router->post('/admin/leads/delete', [LeadController::class, 'delete']);
$router->get('/admin/leads/customer-search', [LeadLookupController::class, 'customerSearch']);
$router->get('/admin/leads/contact-search', [LeadLookupController::class, 'contactSearch']);
$router->get('/admin/leads/customer-context', [LeadLookupController::class, 'customerContext']);
$router->get('/admin/leads/mail-inbox', [LeadMailInboxController::class, 'index']);
$router->get('/admin/leads/mail-inbox/create', [LeadMailInboxController::class, 'create']);
$router->post('/admin/leads/mail-inbox/create', [LeadMailInboxController::class, 'create']);
$router->get('/admin/leads/outlook-inbox', [LeadOutlookInboxController::class, 'index']);
$router->get('/admin/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit']);
$router->post('/admin/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit']);
$router->post('/admin/leads/outlook-inbox/ignore', [LeadOutlookInboxController::class, 'ignore']);
$router->post('/admin/leads/outlook-inbox/refresh', [LeadOutlookInboxController::class, 'refresh']);
$router->get('/admin/offers', [OfferController::class, 'index']);
$router->get('/admin/offers/cooperations', [OfferController::class, 'cooperations']);

$tenderGetRoutes = [
    '/admin/tenders' => 'index',
    '/admin/tenders/show' => 'show',
    '/admin/tenders/create' => 'create',
    '/admin/tenders/edit' => 'edit',
    '/admin/tenders/approval' => 'approval',
    '/admin/tenders/final-documents-mail' => 'finalDocumentsMail',
    '/admin/tenders/document-download' => 'documentDownload',
    '/admin/tenders/document-group-download' => 'documentGroupDownload',
    '/admin/tenders/message-attachment-download' => 'messageAttachmentDownload',
    '/tender/request' => 'publicRequest',
    '/ausschreibung/anfrage' => 'publicRequest',
    '/tender/request-document' => 'publicRequestDocument',
    '/ausschreibung/dokument' => 'publicRequestDocument',
    '/tender/info-document' => 'publicInfoDocument',
    '/ausschreibung/info-dokument' => 'publicInfoDocument',
    '/tender/request-attachment' => 'publicRequestAttachment',
    '/ausschreibung/anhang' => 'publicRequestAttachment',
    '/tender/final-documents' => 'publicFinalDocuments',
    '/ausschreibung/ergebnisdokumente' => 'publicFinalDocuments',
    '/tender/final-document' => 'publicFinalDocument',
    '/ausschreibung/ergebnisdokument' => 'publicFinalDocument',
    '/cron/tender-reminders' => 'remindersCron',
    '/admin/settings/tender-statuses' => 'statusSettings',
];
foreach ($tenderGetRoutes as $routePath => $method) {
    $router->get($routePath, [TenderController::class, $method]);
}

$tenderPostRoutes = [
    '/admin/tenders/create' => 'create',
    '/admin/tenders/edit' => 'edit',
    '/admin/tenders/credentials' => 'credentials',
    '/admin/tenders/delete' => 'delete',
    '/admin/tenders/document-upload' => 'documentUpload',
    '/admin/tenders/document-delete' => 'documentDelete',
    '/admin/tenders/send-approval' => 'sendApproval',
    '/admin/tenders/send-final-documents' => 'sendFinalDocuments',
    '/admin/tenders/document-portal-upload' => 'documentPortalUpload',
    '/admin/tenders/request-create' => 'requestCreate',
    '/admin/tenders/request-resend' => 'requestResend',
    '/admin/tenders/request-delete' => 'requestDelete',
    '/admin/tenders/request-update' => 'requestUpdate',
    '/admin/tenders/request-documents-update' => 'requestDocumentsUpdate',
    '/admin/tenders/request-message' => 'requestMessage',
    '/admin/tenders/request-result' => 'requestResult',
    '/admin/tenders/reminder-save' => 'reminderSave',
    '/admin/tenders/reminder-delete' => 'reminderDelete',
    '/tender/request' => 'publicRequest',
    '/ausschreibung/anfrage' => 'publicRequest',
    '/admin/settings/tender-statuses' => 'statusSettings',
];
foreach ($tenderPostRoutes as $routePath => $method) {
    $router->post($routePath, [TenderController::class, $method]);
}

$revenueGetRoutes = [
    '/admin/revenue',
    '/admin/revenue/overview',
    '/admin/revenue/bookings',
    '/admin/revenue/bookings/show',
    '/admin/revenue/mappings',
    '/admin/revenue/mapping-edit',
    '/admin/revenue/mapping-save',
    '/admin/revenue/customer-mappings',
    '/admin/revenue/customer-mapping-save',
    '/admin/revenue/customer-mapping-disable',
    '/admin/revenue/imports',
    '/admin/revenue/imports/show',
    '/admin/revenue/import-now',
    '/admin/revenue/import-reprocess',
    '/admin/revenue/encoding-repair',
    '/admin/revenue/cron-key-save',
    '/admin/revenue/profiles',
    '/admin/revenue/profile-edit',
    '/admin/revenue/profile-save',
    '/admin/revenue/profile-preview',
    '/admin/revenue/company-imports',
    '/admin/revenue/company-imports/show',
    '/admin/revenue/company-import-reprocess',
    '/admin/revenue/company-import-report-send',
    '/admin/revenue/customer-search',
    '/admin/revenue/customer-addresses',
];
foreach ($revenueGetRoutes as $routePath) {
    $router->get($routePath, [RevenueController::class, 'handle']);
}

$revenuePostRoutes = [
    '/admin/revenue/mapping-save',
    '/admin/revenue/customer-mapping-save',
    '/admin/revenue/customer-mapping-disable',
    '/admin/revenue/import-now',
    '/admin/revenue/import-reprocess',
    '/admin/revenue/encoding-repair',
    '/admin/revenue/cron-key-save',
    '/admin/revenue/profile-save',
    '/admin/revenue/company-import-reprocess',
    '/admin/revenue/company-import-report-send',
];
foreach ($revenuePostRoutes as $routePath) {
    $router->post($routePath, [RevenueController::class, 'handle']);
}

return $router;
