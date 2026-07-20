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

$router->get('/admin/tools/structure-check', [StructureCheckController::class, 'show'], 'system.view');
$router->get('/admin/customers', [CustomerController::class, 'index'], 'customers.view');
$router->get('/admin/customers/show', [CustomerController::class, 'show'], 'customers.view');
$router->get('/admin/customers/edit', [CustomerController::class, 'edit'], 'customers.edit');
$router->post('/admin/customers/edit', [CustomerController::class, 'edit'], 'customers.edit');
$router->get('/admin/customer-contacts', [CustomerContactController::class, 'index'], 'customers.view');
$router->post('/admin/customer-contacts', [CustomerContactController::class, 'index'], 'customers.edit');
$router->get('/admin/customer-contacts/search', [CustomerContactController::class, 'search'], 'customers.view');
$router->get('/admin/customer-contact/edit', [CustomerContactController::class, 'edit'], 'customers.edit');
$router->post('/admin/customer-contact/edit', [CustomerContactController::class, 'edit'], 'customers.edit');
$router->post('/admin/customer-contact/delete', [CustomerContactController::class, 'delete'], 'customers.edit');
$router->get('/admin/customer-addresses', [CustomerAddressController::class, 'index'], 'customers.view');
$router->get('/admin/customer-addresses/search', [CustomerAddressController::class, 'search'], 'customers.view');
$router->get('/admin/settings/dashboard-greetings', [DashboardGreetingController::class, 'index'], 'settings.dashboard');
$router->post('/admin/settings/dashboard-greetings', [DashboardGreetingController::class, 'index'], 'settings.dashboard');
$router->get('/admin/settings/design-patterns', [DesignPatternController::class, 'show'], 'settings.design');
$router->get('/admin/settings/design', [DesignSettingsController::class, 'index'], 'settings.design');
$router->post('/admin/settings/design', [DesignSettingsController::class, 'index'], 'settings.design');
$router->get('/admin/settings/design-system', [DesignSystemController::class, 'show'], 'settings.design');
$router->post('/admin/settings/design-system/spacing', [DesignSystemController::class, 'saveSpacing'], 'settings.design');
$router->get('/admin/settings/block-templates', [OfferBlockTemplateController::class, 'index'], 'offers.edit');
$router->post('/admin/settings/block-templates', [OfferBlockTemplateController::class, 'index'], 'offers.edit');
$router->get('/admin/offers/block-templates', [OfferBlockTemplateController::class, 'index'], 'offers.edit');
$router->post('/admin/offers/block-templates', [OfferBlockTemplateController::class, 'index'], 'offers.edit');
$router->get('/admin/settings/lead-statuses', [LeadStatusController::class, 'index'], 'offers.templates');
$router->post('/admin/settings/lead-statuses', [LeadStatusController::class, 'index'], 'offers.templates');
$router->get('/admin/settings/signatures', [SignatureSettingsController::class, 'index'], 'settings.signatures');
$router->post('/admin/settings/signatures', [SignatureSettingsController::class, 'index'], 'settings.signatures');
$router->get('/admin/signature', [UserSignatureController::class, 'index'], Router::LOGIN);
$router->post('/admin/signature', [UserSignatureController::class, 'index'], Router::LOGIN);
$router->get('/admin/tools/fuel-table', [ReferenceDataToolsController::class, 'fuelTable'], Router::LOGIN);
$router->get('/admin/tools/exchange-rates', [ReferenceDataToolsController::class, 'exchangeRates'], Router::LOGIN);
$router->get('/admin/tools/route-distance', [RouteDistanceController::class, 'show'], 'customers.view');
$router->get('/admin/tools/route-distance/address-search', [RouteDistanceController::class, 'addressSearch'], 'customers.view');
$router->post('/admin/tools/route-distance/calculate', [RouteDistanceController::class, 'calculate'], 'customers.view');
$router->post('/admin/tools/route-distance/save', [RouteDistanceController::class, 'save'], 'customers.edit');
$router->post('/admin/tools/route-distance/delete', [RouteDistanceController::class, 'delete'], 'customers.edit');
$router->get('/admin/leads', [LeadController::class, 'index'], 'customers.view');
$router->get('/admin/leads/calendar', [LeadController::class, 'calendar'], 'customers.view');
$router->get('/admin/leads/create', [LeadController::class, 'create'], 'customers.edit');
$router->post('/admin/leads/create', [LeadController::class, 'create'], 'customers.edit');
$router->get('/admin/leads/edit', [LeadController::class, 'edit'], 'customers.edit');
$router->post('/admin/leads/edit', [LeadController::class, 'edit'], 'customers.edit');
$router->get('/admin/leads/show', [LeadController::class, 'show'], 'customers.view');
$router->post('/admin/leads/show', [LeadController::class, 'show'], 'customers.edit');
$router->post('/admin/leads/entry-create', [LeadController::class, 'entryCreate'], 'customers.edit');
$router->post('/admin/leads/delete', [LeadController::class, 'delete'], 'customers.edit');
$router->get('/admin/leads/customer-search', [LeadLookupController::class, 'customerSearch'], 'customers.view');
$router->get('/admin/leads/contact-search', [LeadLookupController::class, 'contactSearch'], 'customers.view');
$router->get('/admin/leads/customer-context', [LeadLookupController::class, 'customerContext'], 'customers.view');
$router->get('/admin/leads/mail-inbox', [LeadMailInboxController::class, 'index'], 'customers.edit');
$router->get('/admin/leads/mail-inbox/create', [LeadMailInboxController::class, 'create'], 'customers.edit');
$router->post('/admin/leads/mail-inbox/create', [LeadMailInboxController::class, 'create'], 'customers.edit');
$router->get('/admin/leads/outlook-inbox', [LeadOutlookInboxController::class, 'index'], 'customers.edit');
$router->get('/admin/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit'], 'customers.edit');
$router->post('/admin/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit'], 'customers.edit');
$router->post('/admin/leads/outlook-inbox/ignore', [LeadOutlookInboxController::class, 'ignore'], 'customers.edit');
$router->post('/admin/leads/outlook-inbox/refresh', [LeadOutlookInboxController::class, 'refresh'], 'customers.edit');
$router->get('/admin/offers', [OfferController::class, 'index'], 'offers.view');
$router->get('/admin/offers/create', [OfferController::class, 'create'], 'offers.edit');
$router->post('/admin/offers/create', [OfferController::class, 'create'], 'offers.edit');
$router->get('/admin/offers/cooperations', [OfferController::class, 'cooperations'], 'offers.view');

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
$tenderGetAccess = [
    '/admin/tenders'=>'tenders.view', '/admin/tenders/show'=>'tenders.view',
    '/admin/tenders/create'=>'tenders.edit', '/admin/tenders/edit'=>'tenders.edit',
    '/admin/tenders/approval'=>'tenders.view', '/admin/tenders/final-documents-mail'=>'tenders.view',
    '/admin/tenders/document-download'=>'tenders.view', '/admin/tenders/document-group-download'=>'tenders.view',
    '/admin/tenders/message-attachment-download'=>'tenders.view',
    '/tender/request'=>Router::PUBLIC, '/ausschreibung/anfrage'=>Router::PUBLIC,
    '/tender/request-document'=>Router::PUBLIC, '/ausschreibung/dokument'=>Router::PUBLIC,
    '/tender/info-document'=>Router::PUBLIC, '/ausschreibung/info-dokument'=>Router::PUBLIC,
    '/tender/request-attachment'=>Router::PUBLIC, '/ausschreibung/anhang'=>Router::PUBLIC,
    '/tender/final-documents'=>Router::PUBLIC, '/ausschreibung/ergebnisdokumente'=>Router::PUBLIC,
    '/tender/final-document'=>Router::PUBLIC, '/ausschreibung/ergebnisdokument'=>Router::PUBLIC,
    '/cron/tender-reminders'=>Router::PUBLIC,
    '/admin/settings/tender-statuses'=>['tenders.view','offers.templates'],
];
foreach ($tenderGetRoutes as $routePath => $method) {
    if (!array_key_exists($routePath, $tenderGetAccess)) { throw new RuntimeException('Tender-GET-Route ohne Access-Deklaration: '.$routePath); }
    $router->get($routePath, [TenderController::class, $method], $tenderGetAccess[$routePath]);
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
$tenderPostAccess = [
    '/admin/tenders/create'=>'tenders.edit', '/admin/tenders/edit'=>'tenders.edit',
    '/admin/tenders/credentials'=>['tenders.view','tenders.credentials.reveal'],
    '/admin/tenders/delete'=>[Router::SUPERADMIN,'tenders.edit'],
    '/admin/tenders/document-upload'=>'tenders.edit', '/admin/tenders/document-delete'=>'tenders.edit',
    '/admin/tenders/send-approval'=>'tenders.edit', '/admin/tenders/send-final-documents'=>'tenders.edit',
    '/admin/tenders/document-portal-upload'=>'tenders.edit', '/admin/tenders/request-create'=>'tenders.edit',
    '/admin/tenders/request-resend'=>'tenders.edit', '/admin/tenders/request-delete'=>'tenders.edit',
    '/admin/tenders/request-update'=>'tenders.edit', '/admin/tenders/request-documents-update'=>'tenders.edit',
    '/admin/tenders/request-message'=>'tenders.edit', '/admin/tenders/request-result'=>'tenders.edit',
    '/admin/tenders/reminder-save'=>'tenders.edit', '/admin/tenders/reminder-delete'=>'tenders.edit',
    '/tender/request'=>Router::PUBLIC, '/ausschreibung/anfrage'=>Router::PUBLIC,
    '/admin/settings/tender-statuses'=>['tenders.view','tenders.edit','offers.templates'],
];
foreach ($tenderPostRoutes as $routePath => $method) {
    if (!array_key_exists($routePath, $tenderPostAccess)) { throw new RuntimeException('Tender-POST-Route ohne Access-Deklaration: '.$routePath); }
    $router->post($routePath, [TenderController::class, $method], $tenderPostAccess[$routePath]);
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
$revenueImportRoutes = ['/admin/revenue/imports','/admin/revenue/imports/show','/admin/revenue/import-now','/admin/revenue/import-reprocess','/admin/revenue/encoding-repair','/admin/revenue/cron-key-save','/admin/revenue/profiles','/admin/revenue/profile-edit','/admin/revenue/profile-save','/admin/revenue/profile-preview','/admin/revenue/company-imports','/admin/revenue/company-imports/show','/admin/revenue/company-import-reprocess','/admin/revenue/company-import-report-send'];
$revenueManageRoutes = ['/admin/revenue/mappings','/admin/revenue/mapping-edit','/admin/revenue/mapping-save','/admin/revenue/customer-mappings','/admin/revenue/customer-mapping-save','/admin/revenue/customer-mapping-disable'];
foreach ($revenueGetRoutes as $routePath) {
    $access = in_array($routePath, $revenueImportRoutes, true) ? 'revenue.import'
        : (in_array($routePath, $revenueManageRoutes, true) ? 'revenue.manage' : 'revenue.view');
    $router->get($routePath, [RevenueController::class, 'handle'], $access);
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
    $access = in_array($routePath, ['/admin/revenue/mapping-save','/admin/revenue/customer-mapping-save','/admin/revenue/customer-mapping-disable'], true)
        ? 'revenue.manage' : 'revenue.import';
    $router->post($routePath, [RevenueController::class, 'handle'], $access);
}

return $router;
