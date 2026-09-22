<?php

use App\Http\Controller\StructureCheckController;
use App\Http\Controller\BackupReportController;
use App\Http\Controller\BackupSettingsController;
use App\Http\Controller\BackupHistoryController;
use App\Http\Controller\BrandAssetController;
use App\Http\Controller\AuthenticationController;
use App\Http\Controller\DataMaintenanceController;
use App\Http\Controller\HelpController;
use App\Http\Controller\ImprovementSuggestionController;
use App\Http\Controller\PublicRequestController;
use App\Http\Controller\PublicAssetController;
use App\Http\Controller\SystemRuntimeController;
use App\Http\Controller\UserAdministrationController;
use App\Http\Controller\CustomerController;
use App\Http\Controller\CustomerReconciliationController;
use App\Http\Controller\CustomerTagController;
use App\Http\Controller\CustomerDocumentController;
use App\Http\Controller\CustomerContactController;
use App\Http\Controller\CustomerAddressController;
use App\Http\Controller\CompanyContactSettingsController;
use App\Http\Controller\CommunicationSettingsController;
use App\Http\Controller\ContactSettingsController;
use App\Http\Controller\DashboardController;
use App\Http\Controller\DashboardGreetingController;
use App\Http\Controller\RouteDistanceController;
use App\Http\Controller\DesignPatternController;
use App\Http\Controller\DesignSettingsController;
use App\Http\Controller\DesignSystemController;
use App\Http\Controller\LeadController;
use App\Http\Controller\LeadCalendarActionController;
use App\Http\Controller\LeadCalendarIntegrationController;
use App\Http\Controller\LeadDocumentController;
use App\Http\Controller\LeadEmailImportController;
use App\Http\Controller\LeadExternalMailController;
use App\Http\Controller\LeadInternalMailController;
use App\Http\Controller\LeadLinkController;
use App\Http\Controller\LeadLookupController;
use App\Http\Controller\LeadMailInboxController;
use App\Http\Controller\LeadMailAccountController;
use App\Http\Controller\LeadMicrosoftOAuthController;
use App\Http\Controller\LeadOutlookInboxController;
use App\Http\Controller\LeadStatusController;
use App\Http\Controller\IntermodalController;
use App\Http\Controller\MailSettingsController;
use App\Http\Controller\MailTemplateSettingsController;
use App\Http\Controller\MonthlyVatCheckActionController;
use App\Http\Controller\NewsletterController;
use App\Http\Controller\OfferBlockTemplateController;
use App\Http\Controller\OfferController;
use App\Http\Controller\OfferSettingsController;
use App\Http\Controller\PublicOfferAssetController;
use App\Http\Controller\ReferenceDataToolsController;
use App\Http\Controller\TrailerLoadingController;
use App\Http\Controller\TransportVehicleController;
use App\Http\Controller\RevenueController;
use App\Http\Controller\SignatureSettingsController;
use App\Http\Controller\SystemAdministrationController;
use App\Http\Controller\SystemCronController;
use App\Http\Controller\ShippingnetAddressController;
use App\Http\Controller\TenderController;
use App\Http\Controller\UserSignatureController;
use App\Http\Router;

$router = new Router();

// Dedicated document root public/signatur: never register the admin application here.
if (($routeSurface ?? '') === 'signature-contact') {
    $router->get('/logo', [BrandAssetController::class, 'loginLogo'], Router::PUBLIC);
    $router->get('/robots.txt', [\App\Http\Controller\SignatureContactController::class, 'robots'], Router::PUBLIC);
    $router->get('/', [\App\Http\Controller\SignatureContactController::class, 'show'], Router::PUBLIC);
    $router->get('/*', [\App\Http\Controller\SignatureContactController::class, 'show'], Router::PUBLIC);
    return $router;
}

// Fallback when the host forwards nested signature URLs to public/index.php.
$router->get('/signatur/logo', [BrandAssetController::class, 'loginLogo'], Router::PUBLIC);
$router->get('/signatur/robots.txt', [\App\Http\Controller\SignatureContactController::class, 'robots'], Router::PUBLIC);
$router->get('/signatur', [\App\Http\Controller\SignatureContactController::class, 'showMounted'], Router::PUBLIC);
$router->get('/signatur/*', [\App\Http\Controller\SignatureContactController::class, 'showMounted'], Router::PUBLIC);

$router->post('/admin/users/notification-preferences', [\App\Http\Controller\UserNotificationSettingsController::class, 'save'], 'users.manage');
$router->get('/admin/settings/tenant-rights', [\App\Http\Controller\TenantAdministrationController::class, 'index'], Router::LOGIN);
$router->get('/admin/tenant-home', [\App\Http\Controller\TenantWorkspaceController::class, 'index'], Router::LOGIN);
$router->post('/admin/tenant-switch', [\App\Http\Controller\TenantWorkspaceController::class, 'index'], Router::LOGIN);
$router->get('/admin/settings/tenant-operations', [\App\Http\Controller\TenantOperationSettingsController::class, 'index'], Router::LOGIN);
$router->post('/admin/settings/tenant-operations', [\App\Http\Controller\TenantOperationSettingsController::class, 'index'], Router::LOGIN);
$router->get('/admin/settings/tenant-design', [\App\Http\Controller\TenantDesignController::class, 'index'], Router::LOGIN);
$router->post('/admin/settings/tenant-design', [\App\Http\Controller\TenantDesignController::class, 'index'], Router::LOGIN);
$router->get('/admin/settings/tenant-memberships', [\App\Http\Controller\TenantMembershipController::class, 'index'], Router::LOGIN);
$router->post('/admin/settings/tenant-memberships', [\App\Http\Controller\TenantMembershipController::class, 'index'], Router::LOGIN);
$router->get('/admin/settings/tenants', [\App\Http\Controller\TenantRegistryController::class, 'index'], Router::LOGIN);
$router->post('/admin/settings/tenants', [\App\Http\Controller\TenantRegistryController::class, 'index'], Router::LOGIN);
$router->get('/admin/tenant-actions', [\App\Http\Controller\TenantActionController::class, 'index'], Router::LOGIN);
$router->post('/admin/tenant-actions', [\App\Http\Controller\TenantActionController::class, 'index'], Router::LOGIN);
$router->get('/admin/tenant-offer-settings', [\App\Http\Controller\OfferScopeSettingsController::class, 'index'], Router::LOGIN);
$router->post('/admin/tenant-offer-settings', [\App\Http\Controller\OfferScopeSettingsController::class, 'index'], Router::LOGIN);
$router->get('/admin/tenant-offers', [\App\Http\Controller\TenantOfferController::class, 'index'], Router::LOGIN);
$router->get('/admin/tenant-role-actions', [\App\Http\Controller\OfferRoleDraftController::class, 'index'], Router::LOGIN);
$router->post('/admin/tenant-role-actions', [\App\Http\Controller\OfferRoleDraftController::class, 'index'], Router::LOGIN);
$router->get('/admin/tenant-permissions', [\App\Http\Controller\TenantPermissionController::class, 'index'], Router::LOGIN);
$router->post('/admin/tenant-permissions', [\App\Http\Controller\TenantPermissionController::class, 'index'], Router::LOGIN);
$router->post('/admin/users/sales-assignment-access', [\App\Http\Controller\SalesAssignmentController::class, 'userSettings'], [Router::SUPERADMIN, 'users.manage']);
$router->get('/admin/sales-assignment-requests', [\App\Http\Controller\SalesAssignmentController::class, 'review'], Router::LOGIN);
$router->post('/admin/sales-assignment-requests', [\App\Http\Controller\SalesAssignmentController::class, 'review'], Router::LOGIN);
$router->get('/admin/sales-assignment-requests/create', [\App\Http\Controller\SalesAssignmentController::class, 'request'], Router::LOGIN);
$router->post('/admin/sales-assignment-requests/create', [\App\Http\Controller\SalesAssignmentController::class, 'request'], Router::LOGIN);
$router->get('/admin/settings/sales-assignments', [\App\Http\Controller\SalesAssignmentController::class, 'settings'], Router::SUPERADMIN);
$router->post('/admin/settings/sales-assignments', [\App\Http\Controller\SalesAssignmentController::class, 'settings'], Router::SUPERADMIN);

$router->get('/robots.txt', [PublicAssetController::class, 'robots'], Router::PUBLIC);
$router->get('/storage/fonts/*', [PublicAssetController::class, 'font'], Router::PUBLIC);

$router->get('/anfrage', [PublicRequestController::class, 'form'], Router::PUBLIC);
$router->get('/admin/transport-requests/create', [\App\Http\Controller\InternalTransportRequestController::class, 'create'], ['customers.view','customers.edit','offers.mail']);
$router->post('/admin/transport-requests/create', [\App\Http\Controller\InternalTransportRequestController::class, 'create'], ['customers.view','customers.edit','offers.mail']);
$router->get('/admin/transport-requests/customers', [\App\Http\Controller\InternalTransportRequestController::class, 'customers'], ['customers.view','customers.edit','offers.mail']);
$router->post('/anfrage', [PublicRequestController::class, 'form'], Router::PUBLIC);
$router->get('/request', [PublicRequestController::class, 'form'], Router::PUBLIC);
$router->post('/request', [PublicRequestController::class, 'form'], Router::PUBLIC);
$router->post('/anfrage/uid-check', [PublicRequestController::class, 'uidCheck'], Router::PUBLIC);
$router->post('/request/uid-check', [PublicRequestController::class, 'uidCheck'], Router::PUBLIC);

$router->post('/admin/improvement-suggestions/create', [ImprovementSuggestionController::class, 'create'], Router::LOGIN);
$router->get('/admin/settings/improvement-suggestions/screenshot', [ImprovementSuggestionController::class, 'screenshot'], Router::LOGIN);
$router->get('/admin/settings/improvement-suggestions/reply-image', [ImprovementSuggestionController::class, 'replyImage'], 'settings.view');

$router->get('/admin/login/microsoft/start', [AuthenticationController::class, 'microsoftStart'], Router::PUBLIC);
$router->get('/admin/login/microsoft/callback', [AuthenticationController::class, 'microsoftCallback'], Router::PUBLIC);
$router->get('/admin/2fa', [AuthenticationController::class, 'twoFactor'], Router::PUBLIC);
$router->get('/admin/logout', [AuthenticationController::class, 'logout'], Router::LOGIN);
$router->get('/admin/login/invite', [AuthenticationController::class, 'inviteLogin'], Router::PUBLIC);
$router->post('/admin/login/invite', [AuthenticationController::class, 'inviteLogin'], Router::PUBLIC);
$router->get('/admin/device-pairing', [AuthenticationController::class, 'devicePairing'], Router::PUBLIC);
$router->post('/admin/device-pairing', [AuthenticationController::class, 'devicePairing'], Router::PUBLIC);

$router->post('/admin/system/debug-mode', [SystemRuntimeController::class, 'debugMode'], Router::LOGIN);
$router->get('/admin/system/build-check', [SystemRuntimeController::class, 'buildCheck'], Router::LOGIN);
$router->post('/admin/system/build-check', [SystemRuntimeController::class, 'buildCheck'], Router::LOGIN);
$router->get('/admin/system/impersonate', [SystemRuntimeController::class, 'impersonate'], Router::SUPERADMIN);
$router->post('/admin/system/impersonate', [SystemRuntimeController::class, 'impersonate'], Router::SUPERADMIN);
$router->get('/admin/system/impersonate/stop', [SystemRuntimeController::class, 'stopImpersonation'], Router::LOGIN);

$router->get('/admin/profile/microsoft-photo', [UserAdministrationController::class, 'microsoftPhoto'], Router::LOGIN);
$router->get('/admin/profile', [UserAdministrationController::class, 'profile'], Router::LOGIN);
$router->post('/admin/profile', [UserAdministrationController::class, 'profile'], Router::LOGIN);
$router->get('/admin/users/invite', [UserAdministrationController::class, 'invite'], 'users.manage');
$router->post('/admin/users/invite', [UserAdministrationController::class, 'invite'], 'users.manage');
$router->get('/admin/users/reassign-records', [UserAdministrationController::class, 'reassignRecords'], 'users.manage');
$router->post('/admin/users/reassign-records', [UserAdministrationController::class, 'reassignRecords'], 'users.manage');
$router->get('/admin/users/edit', [UserAdministrationController::class, 'edit'], 'users.manage');
$router->post('/admin/users/edit', [UserAdministrationController::class, 'edit'], 'users.manage');
$router->get('/admin/roles/edit', [UserAdministrationController::class, 'editRole'], 'users.manage');
$router->post('/admin/roles/edit', [UserAdministrationController::class, 'editRole'], 'users.manage');

$router->get('/admin/help/context', [HelpController::class, 'context'], Router::LOGIN);
$router->get('/admin/help/asset', [HelpController::class, 'asset'], Router::LOGIN);
$router->get('/admin/help/article', [HelpController::class, 'article'], Router::LOGIN);
$router->get('/admin/help', [HelpController::class, 'index'], Router::LOGIN);

$router->get('/admin/settings/monthly-vat-check/report', [DataMaintenanceController::class, 'monthlyVatReport'], Router::SUPERADMIN);
$router->get('/admin/vat-checks/report', [DataMaintenanceController::class, 'monthlyVatReport'], Router::SUPERADMIN);
$router->post('/admin/system/address0-bmd-import-process', [DataMaintenanceController::class, 'address0BmdImport'], Router::SUPERADMIN);
$router->get('/admin/tools/customer-data-compare', [DataMaintenanceController::class, 'customerDataCompare'], Router::SUPERADMIN);
$router->post('/admin/system/mssql-contacts/queue-worker', [DataMaintenanceController::class, 'mssqlQueueWorker'], 'settings.view');

$router->get('/cron/backup-report', [BackupReportController::class, 'send'], Router::PUBLIC);
$router->get('/asset/login-logo', [BrandAssetController::class, 'loginLogo'], Router::PUBLIC);
$router->get('/asset/public-logo', [BrandAssetController::class, 'publicLogo'], Router::PUBLIC);
$router->get('/asset/public-logo-dark', [BrandAssetController::class, 'publicLogoDark'], Router::PUBLIC);
$router->get('/asset/portal-logo', [BrandAssetController::class, 'portalLogo'], Router::PUBLIC);
$router->get('/asset/favicon', [BrandAssetController::class, 'favicon'], Router::PUBLIC);
$router->get('/favicon.ico', [BrandAssetController::class, 'favicon'], Router::PUBLIC);
$router->get('/asset/login-background', [BrandAssetController::class, 'loginBackground'], Router::PUBLIC);
$router->get('/admin/asset', [BrandAssetController::class, 'adminAsset'], Router::LOGIN);
$router->get('/cron/shippingnet-companies', [SystemCronController::class, 'shippingnetCompanies'], Router::PUBLIC);
$router->get('/cron/shippingnet-companies/index.php', [SystemCronController::class, 'shippingnetCompanies'], Router::PUBLIC);
$router->get('/public/cron/shippingnet-companies/index.php', [SystemCronController::class, 'shippingnetCompanies'], Router::PUBLIC);
$router->get('/admin/settings/shippingnet-companies', [ShippingnetAddressController::class, 'index'], Router::SUPERADMIN);
$router->post('/admin/settings/shippingnet-companies', [ShippingnetAddressController::class, 'index'], Router::SUPERADMIN);
$router->get('/admin/settings/shippingnet-companies/search', [ShippingnetAddressController::class, 'search'], Router::SUPERADMIN);
$router->get('/admin/settings/shippingnet-companies/comparison', [ShippingnetAddressController::class, 'comparison'], Router::SUPERADMIN);
$router->post('/admin/settings/shippingnet-companies/vies', [ShippingnetAddressController::class, 'vies'], Router::SUPERADMIN);
$router->post('/admin/settings/shippingnet-companies/adopt-field', [ShippingnetAddressController::class, 'adoptField'], Router::SUPERADMIN);
$router->post('/admin/settings/shippingnet-companies/decision', [\App\Http\Controller\ShippingnetDecisionController::class, 'handle'], Router::SUPERADMIN);
$router->get('/admin/settings/shippingnet-companies/status', [ShippingnetAddressController::class, 'status'], Router::SUPERADMIN);
$router->get('/cron/shippingnet-companies-worker', [SystemCronController::class, 'shippingnetCompaniesWorker'], Router::PUBLIC);
$router->get('/cron/shippingnet-companies-worker/index.php', [SystemCronController::class, 'shippingnetCompaniesWorker'], Router::PUBLIC);
$router->get('/public/cron/shippingnet-companies-worker/index.php', [SystemCronController::class, 'shippingnetCompaniesWorker'], Router::PUBLIC);
$router->get('/cron/monthly-vat-check', [SystemCronController::class, 'monthlyVatCheck'], Router::PUBLIC);
$router->get('/cron/monthly-vat-check/index.php', [SystemCronController::class, 'monthlyVatCheck'], Router::PUBLIC);
$router->get('/public/cron/monthly-vat-check/index.php', [SystemCronController::class, 'monthlyVatCheck'], Router::PUBLIC);
$router->get('/cron/mssql-address-jobs', [SystemCronController::class, 'mssqlAddressJobs'], Router::PUBLIC);
$router->get('/cron/mssql-address-jobs/index.php', [SystemCronController::class, 'mssqlAddressJobs'], Router::PUBLIC);
$router->get('/public/cron/mssql-address-jobs/index.php', [SystemCronController::class, 'mssqlAddressJobs'], Router::PUBLIC);
$router->get('/cron/address0-bmd-import', [SystemCronController::class, 'address0BmdImport'], Router::PUBLIC);
$router->get('/cron/address0-bmd-import/index.php', [SystemCronController::class, 'address0BmdImport'], Router::PUBLIC);
$router->get('/public/cron/address0-bmd-import/index.php', [SystemCronController::class, 'address0BmdImport'], Router::PUBLIC);
$router->get('/cron/contact-data-completion', [SystemCronController::class, 'contactDataCompletion'], Router::PUBLIC);
$router->get('/cron/contact-data-completion/index.php', [SystemCronController::class, 'contactDataCompletion'], Router::PUBLIC);
$router->get('/public/cron/contact-data-completion/index.php', [SystemCronController::class, 'contactDataCompletion'], Router::PUBLIC);
$router->get('/cron/lead-notifications', [SystemCronController::class, 'leadNotifications'], Router::PUBLIC);
$router->get('/cron/lead-notifications/index.php', [SystemCronController::class, 'leadNotifications'], Router::PUBLIC);
$router->get('/public/cron/lead-notifications/index.php', [SystemCronController::class, 'leadNotifications'], Router::PUBLIC);
$router->get('/cron/sales-reminders', [SystemCronController::class, 'salesReminders'], Router::PUBLIC);
$router->get('/cron/sales-reminders/index.php', [SystemCronController::class, 'salesReminders'], Router::PUBLIC);
$router->get('/public/cron/sales-reminders/index.php', [SystemCronController::class, 'salesReminders'], Router::PUBLIC);
$router->get('/cron/newsletters/process', [NewsletterController::class, 'cron'], Router::PUBLIC);
$router->get('/newsletter/unsubscribe', [NewsletterController::class, 'unsubscribe'], Router::PUBLIC);
$router->get('/newsletter/image', [NewsletterController::class, 'image'], Router::PUBLIC);
$router->get('/newsletter/attachment', [NewsletterController::class, 'attachment'], Router::PUBLIC);
$router->get('/newsletter/attachment-image', [NewsletterController::class, 'attachmentImage'], Router::PUBLIC);
$router->get('/admin/settings/backups', [BackupSettingsController::class, 'index'], Router::SUPERADMIN);
$router->get('/admin/settings/backups/logs', [BackupHistoryController::class, 'index'], Router::SUPERADMIN);
$router->post('/admin/settings/backups', [BackupSettingsController::class, 'index'], Router::SUPERADMIN);

$router->get('/admin/intermodal/place-search', [IntermodalController::class, 'placeSearch'], 'offers.edit');
$router->get('/admin/intermodal/road-route', [IntermodalController::class, 'roadRoute'], 'offers.edit');
$router->get('/admin/intermodal/geocode', [IntermodalController::class, 'geocode'], 'offers.edit');
$router->get('/admin/intermodal/pdf-map-diagnostics', [IntermodalController::class, 'pdfMapDiagnostics'], 'offers.edit');

$router->get('/', [DashboardController::class, 'index'], Router::LOGIN);
$router->get('/admin', [DashboardController::class, 'index'], Router::LOGIN);
$router->get('/admin/tools/structure-check', [StructureCheckController::class, 'show'], 'system.view');
$router->get('/admin/tools/customer-reconciliation', [CustomerReconciliationController::class, 'index'], 'customer_reconciliation.view');
$router->post('/admin/tools/customer-reconciliation/upload', [CustomerReconciliationController::class, 'upload'], 'customer_reconciliation.run');
$router->get('/admin/tools/customer-reconciliation/map', [CustomerReconciliationController::class, 'map'], 'customer_reconciliation.run');
$router->post('/admin/tools/customer-reconciliation/analyze', [CustomerReconciliationController::class, 'analyze'], 'customer_reconciliation.run');
$router->get('/admin/tools/customer-reconciliation/progress', [CustomerReconciliationController::class, 'progress'], 'customer_reconciliation.view');
$router->post('/admin/tools/customer-reconciliation/process', [CustomerReconciliationController::class, 'process'], 'customer_reconciliation.run');
$router->get('/admin/tools/customer-reconciliation/review', [CustomerReconciliationController::class, 'review'], 'customer_reconciliation.view');
$router->post('/admin/tools/customer-reconciliation/apply', [CustomerReconciliationController::class, 'apply'], 'customer_reconciliation.run');
$router->get('/admin/tools/customer-reconciliation/download', [CustomerReconciliationController::class, 'download'], 'customer_reconciliation.view');
$router->get('/admin/settings/customer-tags', [CustomerTagController::class, 'index'], 'customer_tags.manage');
$router->post('/admin/settings/customer-tags', [CustomerTagController::class, 'index'], 'customer_tags.manage');
$router->get('/admin/customers', [CustomerController::class, 'index'], 'customers.view');
$router->get('/admin/customers/export', [CustomerController::class, 'export'], 'customers.view');
$router->get('/admin/customers/creation-log', [\App\Http\Controller\CustomerCreationLogController::class, 'index'], Router::SUPERADMIN);
$router->get('/admin/customers/show', [CustomerController::class, 'show'], 'customers.view');
$router->get('/admin/customers/offer-analysis', [CustomerController::class, 'offerAnalysis'], 'offers.analytics');
$router->get('/admin/customers/create', [CustomerController::class, 'create'], 'customers.edit');
$router->post('/admin/customers/create', [CustomerController::class, 'create'], 'customers.edit');
$router->get('/admin/customers/edit', [CustomerController::class, 'edit'], 'customers.edit');
$router->post('/admin/customers/edit', [CustomerController::class, 'edit'], 'customers.edit');
$router->post('/admin/customers/check-vat', [CustomerController::class, 'checkVat'], 'customers.edit');
$router->post('/admin/customers/address-duplicates', [CustomerController::class, 'addressDuplicates'], 'customers.edit');
$router->post('/admin/customers/default-offer-contacts', [CustomerController::class, 'saveDefaultOfferContacts'], 'customers.edit');
$router->post('/admin/customers/request-access/generate', [CustomerController::class, 'generateRequestAccess'], 'customers.edit');
$router->post('/admin/customers/request-access/update', [CustomerController::class, 'updateRequestAccess'], 'customers.edit');
$router->post('/admin/customers/price-lists/generate', [CustomerController::class, 'generatePriceList'], 'customers.edit');
$router->post('/admin/customers/price-lists/activate', [CustomerController::class, 'activatePriceList'], 'customers.edit');
$router->post('/admin/customers/price-lists/configure-access', [CustomerController::class, 'configureFormPriceList'], 'customers.edit');
$router->get('/admin/customers/open-by-phone', [CustomerController::class, 'openByPhone'], 'customers.view');
$router->get('/admin/customers/search', [CustomerController::class, 'search'], 'customers.view');
$router->get('/admin/customers/logo', [CustomerController::class, 'logo'], 'customers.view');
$router->get('/admin/load-securing/image', [CustomerController::class, 'loadSecuringImage'], Router::LOGIN);
$router->get('/admin/customer-contacts', [CustomerContactController::class, 'index'], 'customers.view');
$router->post('/admin/customer-contacts', [CustomerContactController::class, 'index'], 'customers.edit');
$router->get('/admin/address-book-sync', [CustomerContactController::class, 'addressBook'], 'customers.view');
$router->get('/admin/customer-contacts/search', [CustomerContactController::class, 'search'], 'customers.view');
$router->get('/admin/customer-contact/edit', [CustomerContactController::class, 'edit'], 'customers.edit');
$router->post('/admin/customer-contact/edit', [CustomerContactController::class, 'edit'], 'customers.edit');
$router->post('/admin/customer-contact/delete', [CustomerContactController::class, 'delete'], 'customers.edit');
$router->post('/admin/customer-contact/address-book-sync', [CustomerContactController::class, 'syncAddressBook'], 'customers.view');
$router->post('/admin/customer-contacts/address-book-sync-all', [CustomerContactController::class, 'syncAllAddressBook'], 'customers.view');
$router->post('/admin/customer-contacts/address-book-process-queue', [CustomerContactController::class, 'processAddressBookQueue'], 'customers.view');
$router->get('/cron/customer-contact-address-book-sync', [CustomerContactController::class, 'addressBookQueueCron'], Router::PUBLIC);
$router->get('/cron/customer-contact-address-book-sync/index.php', [CustomerContactController::class, 'addressBookQueueCron'], Router::PUBLIC);
$router->get('/public/cron/customer-contact-address-book-sync/index.php', [CustomerContactController::class, 'addressBookQueueCron'], Router::PUBLIC);
$router->get('/admin/customer-contact/introduction', [CustomerContactController::class, 'introduction'], 'customers.view');
$router->post('/admin/customer-contact/introduction', [CustomerContactController::class, 'introduction'], 'customers.edit');
$router->get('/admin/customer-addresses', [CustomerAddressController::class, 'index'], 'customers.view');
$router->get('/admin/customer-addresses/search', [CustomerAddressController::class, 'search'], 'customers.view');
$router->get('/admin/customer-address/edit', [CustomerAddressController::class, 'edit'], 'customers.edit');
$router->post('/admin/customer-address/edit', [CustomerAddressController::class, 'edit'], 'customers.edit');
$router->post('/admin/customer-address/delete', [CustomerAddressController::class, 'delete'], 'customers.edit');
$router->get('/admin/newsletters', [NewsletterController::class, 'index'], 'newsletters.manage');
$router->get('/admin/newsletters/templates', [NewsletterController::class, 'templates'], 'newsletters.manage');
$router->get('/admin/newsletters/templates/create', [NewsletterController::class, 'createCampaignTemplate'], 'newsletters.manage');
$router->post('/admin/newsletters/templates/create', [NewsletterController::class, 'createCampaignTemplate'], 'newsletters.manage');
$router->get('/admin/newsletters/attachments', [NewsletterController::class, 'attachments'], 'newsletters.manage');
$router->post('/admin/newsletters/attachments/upload', [NewsletterController::class, 'uploadAttachment'], 'newsletters.manage');
$router->post('/admin/newsletters/attachments/archive', [NewsletterController::class, 'archiveAttachment'], 'newsletters.manage');
$router->post('/admin/settings/newsletters/attachment-categories/save', [NewsletterController::class, 'saveAttachmentCategory'], 'newsletters.manage');
$router->post('/admin/settings/newsletters/attachment-categories/archive', [NewsletterController::class, 'archiveAttachmentCategory'], 'newsletters.manage');
$router->post('/admin/settings/newsletters/attachment-categories/restore', [NewsletterController::class, 'restoreAttachmentCategory'], 'newsletters.manage');
$router->get('/admin/newsletters/templates/edit', [NewsletterController::class, 'editCampaignTemplate'], 'newsletters.manage');
$router->post('/admin/newsletters/templates/edit', [NewsletterController::class, 'editCampaignTemplate'], 'newsletters.manage');
$router->post('/admin/newsletters/templates/from-campaign', [NewsletterController::class, 'saveCampaignTemplate'], 'newsletters.manage');
$router->post('/admin/newsletters/templates/delete', [NewsletterController::class, 'deleteCampaignTemplate'], 'newsletters.manage');
$router->get('/admin/newsletters/lists/create', [NewsletterController::class, 'createList'], 'newsletters.manage');
$router->post('/admin/newsletters/lists/create', [NewsletterController::class, 'createList'], 'newsletters.manage');
$router->get('/admin/newsletters/lists/show', [NewsletterController::class, 'showList'], 'newsletters.manage');
$router->get('/admin/newsletters/lists/edit', [NewsletterController::class, 'editList'], 'newsletters.manage');
$router->post('/admin/newsletters/lists/edit', [NewsletterController::class, 'editList'], 'newsletters.manage');
$router->post('/admin/newsletters/lists/delete', [NewsletterController::class, 'deleteList'], 'newsletters.manage');
$router->get('/admin/newsletters/campaigns/edit', [NewsletterController::class, 'editCampaign'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/edit', [NewsletterController::class, 'editCampaign'], 'newsletters.manage');
$router->get('/admin/newsletters/system-recipient-preset', [NewsletterController::class, 'systemRecipientPreset'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/apply-template', [NewsletterController::class, 'applyCampaignTemplate'], 'newsletters.manage');
$router->post('/admin/newsletters/company-presentation/customer', [NewsletterController::class, 'prepareCustomerPresentation'], 'newsletters.manage');
$router->get('/admin/newsletters/campaigns/preview', [NewsletterController::class, 'previewCampaign'], 'newsletters.manage');
$router->get('/admin/newsletters/campaigns/progress', [NewsletterController::class, 'campaignProgress'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/feedback', [NewsletterController::class, 'saveCampaignFeedback'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/feedback/customer', [NewsletterController::class, 'prepareCustomerFromFeedback'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/test', [NewsletterController::class, 'testCampaign'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/delete', [NewsletterController::class, 'deleteCampaign'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/duplicate-cancelled', [NewsletterController::class, 'duplicateCancelledCampaign'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/resend-system-contact', [NewsletterController::class, 'resendCampaignToSystemContact'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/queue', [NewsletterController::class, 'queueCampaign'], 'newsletters.manage');
$router->post('/admin/newsletters/campaigns/cancel', [NewsletterController::class, 'cancelCampaignQueue'], 'newsletters.manage');
$router->post('/admin/newsletters/process', [NewsletterController::class, 'processQueue'], 'newsletters.manage');
$router->post('/admin/newsletters/images/upload', [NewsletterController::class, 'uploadImage'], 'newsletters.manage');
$router->post('/admin/newsletters/images/import-attachment', [NewsletterController::class, 'importAttachmentImage'], 'newsletters.manage');
$router->post('/admin/newsletters/images/archive', [NewsletterController::class, 'archiveImage'], 'newsletters.manage');
$router->get('/admin/settings/newsletters', [NewsletterController::class, 'settings'], 'newsletters.manage');
$router->post('/admin/settings/newsletters', [NewsletterController::class, 'settings'], 'newsletters.manage');
$router->get('/admin/settings/dashboard-greetings', [DashboardGreetingController::class, 'index'], 'settings.dashboard');
$router->post('/admin/settings/dashboard-greetings', [DashboardGreetingController::class, 'index'], 'settings.dashboard');
$router->get('/admin/settings/company-contact', [CompanyContactSettingsController::class, 'index'], 'offers.templates');
$router->get('/admin/settings/monthly-vat-check/run', [MonthlyVatCheckActionController::class, 'run'], Router::SUPERADMIN);
$router->post('/admin/settings/monthly-vat-check/run', [MonthlyVatCheckActionController::class, 'run'], Router::SUPERADMIN);
$router->get('/admin/settings/monthly-vat-check/process', [MonthlyVatCheckActionController::class, 'process'], Router::SUPERADMIN);
$router->post('/admin/settings/monthly-vat-check/process', [MonthlyVatCheckActionController::class, 'process'], Router::SUPERADMIN);
$router->post('/admin/settings/monthly-vat-check/cancel', [MonthlyVatCheckActionController::class, 'cancel'], Router::SUPERADMIN);
$router->get('/admin/settings/monthly-vat-check/resend', [MonthlyVatCheckActionController::class, 'resend'], Router::SUPERADMIN);
$router->post('/admin/settings/monthly-vat-check/resend', [MonthlyVatCheckActionController::class, 'resend'], Router::SUPERADMIN);
$router->get('/admin/vat-checks/resend', [MonthlyVatCheckActionController::class, 'resend'], Router::SUPERADMIN);
$router->post('/admin/vat-checks/resend', [MonthlyVatCheckActionController::class, 'resend'], Router::SUPERADMIN);
$router->get('/admin/vat-checks/address-correct', [MonthlyVatCheckActionController::class, 'correctAddress'], Router::SUPERADMIN);
$router->post('/admin/vat-checks/address-correct', [MonthlyVatCheckActionController::class, 'correctAddress'], Router::SUPERADMIN);
$router->get('/admin/settings/monthly-vat-check/report.csv', [MonthlyVatCheckActionController::class, 'csv'], Router::SUPERADMIN);
$router->get('/admin/vat-checks/report.csv', [MonthlyVatCheckActionController::class, 'csv'], Router::SUPERADMIN);
$router->get('/admin/settings/monthly-vat-check/hmrc-test', [MonthlyVatCheckActionController::class, 'testHmrc'], Router::SUPERADMIN);
$router->post('/admin/settings/monthly-vat-check/hmrc-test', [MonthlyVatCheckActionController::class, 'testHmrc'], Router::SUPERADMIN);
$router->post('/admin/settings/company-contact', [CompanyContactSettingsController::class, 'index'], 'offers.templates');
$router->get('/admin/settings/contacts', [ContactSettingsController::class, 'index'], 'offers.blocks');
$router->post('/admin/settings/contacts', [ContactSettingsController::class, 'index'], 'offers.blocks');
$router->get('/admin/offers/contacts', [ContactSettingsController::class, 'index'], 'offers.blocks');
$router->post('/admin/offers/contacts', [ContactSettingsController::class, 'index'], 'offers.blocks');
$router->get('/admin/offers/freight', [OfferSettingsController::class, 'freight'], 'offers.edit');
$router->post('/admin/offers/freight', [OfferSettingsController::class, 'freight'], 'offers.edit');
$router->get('/admin/offers/freight-template', [OfferSettingsController::class, 'freightTemplate'], 'offers.edit');
$router->get('/admin/settings/offer-numbering', [OfferSettingsController::class, 'numbering'], 'offers.templates');
$router->post('/admin/settings/offer-numbering', [OfferSettingsController::class, 'numbering'], 'offers.templates');
$router->get('/admin/offers/settings', [OfferSettingsController::class, 'numbering'], 'offers.templates');
$router->post('/admin/offers/settings', [OfferSettingsController::class, 'numbering'], 'offers.templates');
$router->get('/admin/settings/block-groups', [OfferSettingsController::class, 'blockGroups'], 'offers.blocks');
$router->post('/admin/settings/block-groups', [OfferSettingsController::class, 'blockGroups'], 'offers.blocks');
$router->get('/admin/offers/block-groups', [OfferSettingsController::class, 'blockGroups'], 'offers.blocks');
$router->post('/admin/offers/block-groups', [OfferSettingsController::class, 'blockGroups'], 'offers.blocks');
$router->get('/admin/settings/services', [OfferSettingsController::class, 'services'], 'offers.services');
$router->post('/admin/settings/services', [OfferSettingsController::class, 'services'], 'offers.services');
$router->get('/admin/offers/services', [OfferSettingsController::class, 'legacyServices'], 'offers.services');
$router->post('/admin/offers/services', [OfferSettingsController::class, 'legacyServices'], 'offers.services');
$router->get('/admin/settings/sea-freight', [\App\Http\Controller\SeaFreightSettingsController::class, 'index'], 'offers.blocks');
$router->post('/admin/settings/sea-freight', [\App\Http\Controller\SeaFreightSettingsController::class, 'index'], 'offers.blocks');
$router->get('/admin/settings/blocks', [OfferSettingsController::class, 'blocks'], 'offers.blocks');
$router->post('/admin/settings/blocks', [OfferSettingsController::class, 'blocks'], 'offers.blocks');
$router->get('/admin/offers/blocks', [OfferSettingsController::class, 'blocks'], 'offers.blocks');
$router->post('/admin/offers/blocks', [OfferSettingsController::class, 'blocks'], 'offers.blocks');
$router->get('/admin/offers/svs-insurance', [OfferSettingsController::class, 'svsInsurance'], 'offers.blocks');
$router->post('/admin/offers/svs-insurance', [OfferSettingsController::class, 'svsInsurance'], 'offers.blocks');
$router->get('/admin/settings/fuel-surcharges', [OfferSettingsController::class, 'surcharges'], 'offers.blocks');
$router->post('/admin/settings/fuel-surcharges', [OfferSettingsController::class, 'surcharges'], 'offers.blocks');
$router->get('/admin/offers/surcharges', [OfferSettingsController::class, 'surcharges'], 'offers.blocks');
$router->post('/admin/offers/surcharges', [OfferSettingsController::class, 'surcharges'], 'offers.blocks');
$router->get('/admin/settings/tariff-countries', [OfferSettingsController::class, 'tariffCountries'], 'offers.tariffs');
$router->post('/admin/settings/tariff-countries', [OfferSettingsController::class, 'tariffCountries'], 'offers.tariffs');
$router->get('/admin/offers/tariff-countries', [OfferSettingsController::class, 'tariffCountries'], 'offers.tariffs');
$router->post('/admin/offers/tariff-countries', [OfferSettingsController::class, 'tariffCountries'], 'offers.tariffs');
$router->get('/admin/settings/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/admin/settings/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/admin/offers/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/admin/offers/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/admin/settings/matrix-admin', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/admin/settings/matrix-admin', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/admin/offers/matrix-admin', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/admin/offers/matrix-admin', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/admin/settings/freight-import', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/admin/settings/freight-import', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/admin/settings/price-adjustments', [OfferSettingsController::class, 'priceAdjustments'], 'offers.price_adjustments');
$router->post('/admin/settings/price-adjustments', [OfferSettingsController::class, 'priceAdjustments'], 'offers.price_adjustments');
$router->get('/admin/offers/price-adjustments', [OfferSettingsController::class, 'priceAdjustments'], 'offers.price_adjustments');
$router->post('/admin/offers/price-adjustments', [OfferSettingsController::class, 'priceAdjustments'], 'offers.price_adjustments');
$router->get('/admin/settings/design-patterns', [DesignPatternController::class, 'show'], 'settings.design');
$router->get('/admin/settings/design', [DesignSettingsController::class, 'index'], 'settings.design');
$router->post('/admin/settings/design', [DesignSettingsController::class, 'index'], 'settings.design');
$router->get('/admin/settings/project-colors', [DesignSettingsController::class, 'projectColors'], 'offers.templates');
$router->post('/admin/settings/project-colors', [DesignSettingsController::class, 'projectColors'], 'offers.templates');
$router->get('/admin/settings/customer-portal', [CommunicationSettingsController::class, 'customerPortal'], 'offers.templates');
$router->post('/admin/settings/customer-portal', [CommunicationSettingsController::class, 'customerPortal'], 'offers.templates');
$router->get('/admin/settings/contact-data-completion', [CommunicationSettingsController::class, 'contactDataCompletion'], Router::SUPERADMIN);
$router->post('/admin/settings/contact-data-completion', [CommunicationSettingsController::class, 'contactDataCompletion'], Router::SUPERADMIN);
$router->post('/admin/settings/contact-data-completion/run', [CommunicationSettingsController::class, 'runContactDataCompletion'], Router::SUPERADMIN);
$router->post('/admin/settings/contact-data-completion/test', [CommunicationSettingsController::class, 'testContactDataCompletion'], Router::SUPERADMIN);
$router->post('/admin/settings/contact-data-completion/report-to-me', [CommunicationSettingsController::class, 'reportContactDataCompletion'], Router::SUPERADMIN);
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
$router->get('/admin/settings/mail', [MailSettingsController::class, 'index'], 'settings.mail');
$router->post('/admin/settings/mail', [MailSettingsController::class, 'index'], 'settings.mail');
$router->get('/admin/settings/mail/run-sales-reminders', [MailSettingsController::class, 'runSalesReminders'], ['settings.mail','offers.mail']);
$router->get('/admin/settings/mail/oauth/start', [MailSettingsController::class, 'oauthStart'], 'settings.mail');
$router->get('/admin/settings/mail/oauth/callback', [MailSettingsController::class, 'oauthCallback'], 'settings.mail');
$router->get('/admin/settings/mail/oauth/disconnect', [MailSettingsController::class, 'oauthDisconnect'], 'settings.mail');
$router->get('/admin/settings/mail-templates', [MailTemplateSettingsController::class, 'index'], 'settings.mail');
$router->post('/admin/settings/mail-templates', [MailTemplateSettingsController::class, 'index'], 'settings.mail');
$router->get('/admin/users', [SystemAdministrationController::class, 'users'], 'users.manage');
$router->get('/admin/roles', [SystemAdministrationController::class, 'roles'], 'users.manage');
$router->post('/admin/roles', [SystemAdministrationController::class, 'roles'], 'users.manage');
$router->get('/admin/system/oauth-login', [SystemAdministrationController::class, 'oauthLogin'], 'system.view');
$router->post('/admin/system/oauth-login', [SystemAdministrationController::class, 'oauthLogin'], 'system.view');
$router->get('/admin/system/view-as-role', [SystemAdministrationController::class, 'viewAsRole'], Router::SUPERADMIN);
$router->post('/admin/system/view-as-role', [SystemAdministrationController::class, 'viewAsRole'], Router::SUPERADMIN);
$router->get('/admin/system/test-500', [SystemAdministrationController::class, 'test500'], 'system.view');
$router->post('/admin/system/test-500', [SystemAdministrationController::class, 'test500'], 'system.view');
$router->get('/admin/settings/address-data-quality', [SystemAdministrationController::class, 'addressDataQuality'], Router::SUPERADMIN);
$router->get('/admin/settings/monthly-vat-check', [SystemAdministrationController::class, 'monthlyVatCheck'], Router::SUPERADMIN);
$router->get('/admin/dashboard/monthly-vat-progress', [SystemCronController::class, 'monthlyVatProgress'], Router::SUPERADMIN);
$router->post('/admin/settings/monthly-vat-check', [SystemAdministrationController::class, 'monthlyVatCheck'], Router::SUPERADMIN);
$router->get('/admin/vat-checks', [SystemAdministrationController::class, 'vatChecks'], Router::SUPERADMIN);
$router->get('/admin/system/mssql-contacts', [SystemAdministrationController::class, 'mssqlContacts'], 'settings.view');
$router->post('/admin/system/mssql-contacts', [SystemAdministrationController::class, 'mssqlContacts'], 'settings.view');
$router->get('/admin/system/mssql-drivers', [SystemAdministrationController::class, 'mssqlDrivers'], 'settings.view');
$router->get('/admin/networks', [SystemAdministrationController::class, 'trustedNetworks'], 'networks.manage');
$router->post('/admin/networks', [SystemAdministrationController::class, 'trustedNetworks'], 'networks.manage');
$router->get('/admin/settings/trusted-networks', [SystemAdministrationController::class, 'trustedNetworks'], 'networks.manage');
$router->post('/admin/settings/trusted-networks', [SystemAdministrationController::class, 'trustedNetworks'], 'networks.manage');
$router->get('/admin/settings/help', [SystemAdministrationController::class, 'help'], 'system.view');
$router->post('/admin/settings/help', [SystemAdministrationController::class, 'help'], 'system.view');
$router->get('/admin/settings/logging', [SystemAdministrationController::class, 'logging'], 'logging.view');
$router->post('/admin/settings/logging', [SystemAdministrationController::class, 'logging'], 'logging.view');
$router->get('/admin/settings/improvement-suggestions', [SystemAdministrationController::class, 'improvementSuggestions'], 'settings.view');
$router->get('/admin/system', [SystemAdministrationController::class, 'status'], 'system.view');
$router->post('/admin/system', [SystemAdministrationController::class, 'status'], 'system.view');
$router->get('/admin/system/compatibility', [SystemAdministrationController::class, 'compatibility'], Router::SUPERADMIN);
$router->get('/admin/system/cron-jobs', [SystemAdministrationController::class, 'cronJobs'], Router::SUPERADMIN);
$router->post('/admin/system/cron-jobs', [SystemAdministrationController::class, 'cronJobs'], Router::SUPERADMIN);
$router->get('/admin/settings', [SystemAdministrationController::class, 'settings'], 'settings.view');
$router->get('/admin/settings/block-categories', [SystemAdministrationController::class, 'blockCategories'], 'offers.blocks');
$router->get('/admin/settings/customer-defaults', [SystemAdministrationController::class, 'customerDefaults'], 'settings.view');
$router->post('/admin/settings/customer-defaults', [SystemAdministrationController::class, 'customerDefaults'], 'settings.view');
$router->get('/admin/settings/european-holidays', [SystemAdministrationController::class, 'europeanHolidays'], Router::LOGIN);
$router->get('/admin/tools/european-holidays', [SystemAdministrationController::class, 'europeanHolidays'], Router::LOGIN);
$router->get('/admin/settings/upload-info', [SystemAdministrationController::class, 'uploadInfo'], 'settings.design');
$router->get('/admin/settings/m365-login', [SystemAdministrationController::class, 'oauthLoginAlias'], 'system.view');
$router->get('/admin/settings/microsoft-login', [SystemAdministrationController::class, 'oauthLoginAlias'], 'system.view');
$router->get('/admin/settings/oauth-login', [SystemAdministrationController::class, 'oauthLoginAlias'], 'system.view');
$router->get('/admin/settings/mail-css-check', [SystemAdministrationController::class, 'mailCssCheck'], 'settings.mail');
$router->get('/admin/settings/mail-html-check', [SystemAdministrationController::class, 'mailHtmlCheck'], 'settings.mail');
$router->get('/admin/settings/improvement-suggestions/show', [SystemAdministrationController::class, 'improvementSuggestionShow'], 'settings.view');
$router->post('/admin/settings/improvement-suggestions/show', [SystemAdministrationController::class, 'improvementSuggestionShow'], 'settings.view');
$router->get('/admin/settings/tariffs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/admin/settings/tariffs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/admin/signature', [UserSignatureController::class, 'index'], Router::LOGIN);
$router->post('/admin/signature', [UserSignatureController::class, 'index'], Router::LOGIN);
$router->get('/admin/tools/fuel-table', [ReferenceDataToolsController::class, 'fuelTable'], Router::LOGIN);
$router->get('/admin/tools/trailer-loading', [TrailerLoadingController::class, 'index'], Router::LOGIN);
$router->post('/admin/tools/trailer-loading', [TrailerLoadingController::class, 'index'], Router::LOGIN);
$router->get('/admin/tools/transport-vehicles', [TransportVehicleController::class, 'index'], 'transport.manage');
$router->post('/admin/tools/transport-vehicles', [TransportVehicleController::class, 'index'], 'transport.manage');
$router->get('/admin/tools/exchange-rates', [ReferenceDataToolsController::class, 'exchangeRates'], Router::LOGIN);
$router->get('/admin/tools/address-map/saved', [\App\Http\Controller\AddressMapController::class, 'saved'], 'customers.view');
$router->post('/admin/tools/address-map/delete', [\App\Http\Controller\AddressMapController::class, 'delete'], 'customers.edit');
$router->post('/admin/tools/address-map/save', [\App\Http\Controller\AddressMapController::class, 'save'], 'customers.edit');
$router->post('/admin/tools/address-map/pdf', [\App\Http\Controller\AddressMapController::class, 'pdf'], 'customers.view');
$router->get('/admin/tools/address-map/lead', [\App\Http\Controller\LeadAddressMapController::class, 'index'], 'customers.edit');
$router->post('/admin/leads/address-map', [\App\Http\Controller\LeadAddressMapController::class, 'assign'], 'customers.edit');
$router->post('/admin/offers/address-map', [\App\Http\Controller\OfferAddressMapController::class, 'assign'], 'offers.edit');
$router->get('/admin/tools/address-map', [\App\Http\Controller\AddressMapController::class, 'index'], 'customers.view');
$router->get('/admin/tools/address-map/customers', [\App\Http\Controller\AddressMapController::class, 'customers'], 'customers.view');
$router->post('/admin/tools/address-map/prepare', [\App\Http\Controller\AddressMapController::class, 'prepare'], 'customers.view');
$router->post('/admin/tools/address-map/locate', [\App\Http\Controller\AddressMapController::class, 'locate'], 'customers.view');
$router->get('/admin/tools/route-distance', [RouteDistanceController::class, 'show'], 'customers.view');
$router->get('/admin/tools/route-distance/address-search', [RouteDistanceController::class, 'addressSearch'], 'customers.view');
$router->post('/admin/tools/route-distance/calculate', [RouteDistanceController::class, 'calculate'], 'customers.view');
$router->post('/admin/tools/route-distance/save', [RouteDistanceController::class, 'save'], 'customers.edit');
$router->post('/admin/tools/route-distance/delete', [RouteDistanceController::class, 'delete'], 'customers.edit');
$router->get('/admin/leads', [\App\Http\Controller\TenantLeadController::class, 'index'], 'customers.view');
$router->get('/admin/documents', [CustomerDocumentController::class, 'index'], 'customers.view');
$router->get('/admin/documents/offer-search', [CustomerDocumentController::class, 'offerSearch'], 'customers.view');
$router->get('/admin/documents/edit', [CustomerDocumentController::class, 'edit'], 'customers.edit');
$router->post('/admin/documents/edit', [CustomerDocumentController::class, 'edit'], 'customers.edit');
$router->get('/admin/documents/show', [CustomerDocumentController::class, 'show'], 'customers.view');
$router->post('/admin/documents/upload', [CustomerDocumentController::class, 'upload'], 'customers.edit');
$router->get('/admin/documents/download', [CustomerDocumentController::class, 'download'], 'customers.view');
$router->get('/admin/documents/pdf', [CustomerDocumentController::class, 'pdf'], 'customers.view');
$router->post('/admin/documents/action', [CustomerDocumentController::class, 'action'], 'customers.edit');
$router->get('/admin/settings/documents', [DesignSettingsController::class, 'documentsRedirect'], 'settings.design');
$router->post('/admin/settings/documents', [DesignSettingsController::class, 'documentsRedirect'], 'settings.design');
$router->get('/dokument', [CustomerDocumentController::class, 'publicPortal'], Router::PUBLIC);
$router->get('/dokument/download', [CustomerDocumentController::class, 'publicDownload'], Router::PUBLIC);
$router->get('/admin/tenant-leads/customer-search', [\App\Http\Controller\TenantLeadFormController::class, 'customers'], 'customers.edit');
$router->get('/admin/leads/calendar', [LeadController::class, 'calendar'], 'customers.view');
$router->get('/admin/leads/create', [\App\Http\Controller\TenantLeadFormController::class, 'create'], 'customers.edit');
$router->post('/admin/leads/create', [\App\Http\Controller\TenantLeadFormController::class, 'create'], 'customers.edit');
$router->get('/admin/leads/edit', [\App\Http\Controller\TenantLeadFormController::class, 'edit'], 'customers.edit');
$router->post('/admin/leads/edit', [\App\Http\Controller\TenantLeadFormController::class, 'edit'], 'customers.edit');
$router->get('/admin/leads/show', [\App\Http\Controller\TenantLeadController::class, 'show'], 'customers.view');
$router->post('/admin/leads/show', [\App\Http\Controller\TenantLeadController::class, 'show'], 'customers.edit');
$router->post('/admin/leads/entry-create', [LeadController::class, 'entryCreate'], 'customers.edit');
$router->post('/admin/leads/delete', [LeadController::class, 'delete'], 'customers.edit');
$router->get('/admin/leads/customer-search', [LeadLookupController::class, 'customerSearch'], 'customers.view');
$router->get('/admin/leads/contact-search', [LeadLookupController::class, 'contactSearch'], 'customers.view');
$router->get('/admin/leads/customer-context', [LeadLookupController::class, 'customerContext'], 'customers.view');
$router->get('/admin/leads/mail-inbox', [LeadMailInboxController::class, 'index'], 'customers.edit');
$router->get('/mail', [LeadMailInboxController::class, 'wemail'], 'customers.edit');
$router->get('/mail/attachment', [LeadMailInboxController::class, 'attachment'], 'customers.edit');
$router->get('/mail/compose', [LeadMailInboxController::class, 'compose'], 'customers.edit');
$router->post('/mail/compose', [LeadMailInboxController::class, 'compose'], 'customers.edit');
$router->post('/mail/folders/ensure-done', [LeadMailInboxController::class, 'ensureDoneFolder'], 'customers.edit');
$router->post('/mail/move', [LeadMailInboxController::class, 'move'], 'customers.edit');
$router->post('/mail/delete', [LeadMailInboxController::class, 'delete'], 'customers.edit');
$router->get('/mail/attachments/assign', [LeadMailInboxController::class, 'assignAttachments'], 'customers.edit');
$router->post('/mail/attachments/assign', [LeadMailInboxController::class, 'assignAttachments'], 'customers.edit');
$router->get('/mail/assign/search', [\App\Http\Controller\WeMailAssignmentLookupController::class, 'search'], 'customers.edit');
$router->get('/mail/assign', [LeadMailInboxController::class, 'assignAttachments'], 'customers.edit');
$router->post('/mail/assign', [LeadMailInboxController::class, 'assignAttachments'], 'customers.edit');
$router->get('/admin/wemail', [LeadMailInboxController::class, 'wemail'], 'customers.edit');
$router->get('/admin/leads/mail-inbox/create', [LeadMailInboxController::class, 'create'], 'customers.edit');
$router->post('/admin/leads/mail-inbox/create', [LeadMailInboxController::class, 'create'], 'customers.edit');
$router->get('/admin/leads/mail-accounts', [LeadMailAccountController::class, 'index'], 'customers.edit');
$router->post('/admin/leads/mail-accounts/add-mailbox', [LeadMailAccountController::class, 'addMailbox'], 'customers.edit');
$router->post('/admin/leads/mail-accounts/update-mailbox', [LeadMailAccountController::class, 'updateMailbox'], 'customers.edit');
$router->post('/admin/leads/mail-accounts/remove-mailbox', [LeadMailAccountController::class, 'removeMailbox'], 'customers.edit');
$router->post('/admin/leads/mail-accounts/set-default', [LeadMailAccountController::class, 'setDefault'], 'customers.edit');
$router->post('/admin/leads/mail-accounts/set-default-sender', [LeadMailAccountController::class, 'setDefaultSender'], 'customers.edit');
$router->post('/admin/leads/mail-accounts/disconnect', [LeadMailAccountController::class, 'disconnect'], 'customers.edit');
$router->post('/admin/leads/calendar/pull-all', [LeadCalendarActionController::class, 'pullAll'], 'customers.edit');
$router->get('/admin/leads/pull', [LeadCalendarActionController::class, 'pull'], 'customers.edit');
$router->post('/admin/leads/calendar/sync-all', [LeadCalendarActionController::class, 'syncAll'], 'customers.edit');
$router->post('/admin/leads/calendar/resync-appointments', [LeadCalendarActionController::class, 'resyncAppointments'], 'customers.edit');
$router->get('/admin/leads/sync', [LeadCalendarActionController::class, 'sync'], 'customers.edit');
$router->post('/admin/leads/recreate-outlook', [LeadCalendarActionController::class, 'recreateOutlook'], 'customers.edit');
$router->get('/webhooks/microsoft/lead-calendar', [LeadCalendarIntegrationController::class, 'webhook'], Router::PUBLIC);
$router->post('/webhooks/microsoft/lead-calendar', [LeadCalendarIntegrationController::class, 'webhook'], Router::PUBLIC);
$router->get('/cron/lead-calendar-sync', [LeadCalendarIntegrationController::class, 'cron'], Router::PUBLIC);
$router->get('/cron/lead-calendar-sync/index.php', [LeadCalendarIntegrationController::class, 'cron'], Router::PUBLIC);
$router->get('/public/cron/lead-calendar-sync/index.php', [LeadCalendarIntegrationController::class, 'cron'], Router::PUBLIC);
$router->post('/admin/leads/document-upload', [LeadDocumentController::class, 'upload'], 'customers.edit');
$router->get('/admin/leads/document-download', [LeadDocumentController::class, 'download'], 'customers.view');
$router->post('/admin/leads/document-delete', [LeadDocumentController::class, 'delete'], 'customers.edit');
$router->get('/admin/leads/pdf', [LeadDocumentController::class, 'pdf'], 'customers.view');
$router->get('/admin/leads/pdf-with-documents', [LeadDocumentController::class, 'pdfWithDocuments'], 'customers.view');
$router->get('/admin/leads/send-internal', [LeadInternalMailController::class, 'show'], 'offers.mail');
$router->post('/admin/leads/send-internal', [LeadInternalMailController::class, 'send'], 'offers.mail');
$router->get('/admin/leads/send-external', [LeadExternalMailController::class, 'show'], 'offers.mail');
$router->post('/admin/leads/send-external', [LeadExternalMailController::class, 'send'], 'offers.mail');
$router->get('/admin/leads/link-search', [LeadLinkController::class, 'search'], 'customers.view');
$router->get('/admin/leads/email-import', [LeadEmailImportController::class, 'show'], 'customers.edit');
$router->post('/admin/leads/email-import', [LeadEmailImportController::class, 'import'], 'customers.edit');
$router->get('/admin/leads/microsoft/connect', [LeadMicrosoftOAuthController::class, 'connect'], Router::LOGIN);
$router->get('/admin/leads/microsoft/callback', [LeadMicrosoftOAuthController::class, 'callback'], Router::LOGIN);
$router->post('/admin/leads/microsoft/disconnect', [LeadMicrosoftOAuthController::class, 'disconnect'], Router::LOGIN);
$router->get('/admin/leads/outlook-inbox', [LeadOutlookInboxController::class, 'index'], 'customers.edit');
$router->get('/admin/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit'], 'customers.edit');
$router->post('/admin/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit'], 'customers.edit');
$router->post('/admin/leads/outlook-inbox/ignore', [LeadOutlookInboxController::class, 'ignore'], 'customers.edit');
$router->post('/admin/leads/outlook-inbox/refresh', [LeadOutlookInboxController::class, 'refresh'], 'customers.edit');
$router->get('/admin/offers/statistik/kunden.xlsx', [\App\Http\Controller\OfferTypeStatisticsController::class, 'exportCustomers'], ['offers.view','offers.analytics']);
$router->get('/admin/offers/statistik/angebote.xlsx', [\App\Http\Controller\OfferTypeStatisticsController::class, 'exportOffers'], ['offers.view','offers.analytics']);
$router->get('/admin/offers/statistik/angebote', [\App\Http\Controller\OfferTypeStatisticsController::class, 'offers'], ['offers.view','offers.analytics']);
$router->get('/admin/offers/statistik', [\App\Http\Controller\OfferTypeStatisticsController::class, 'index'], ['offers.view','offers.analytics']);
$router->get('/admin/offers/analysis', [\App\Http\Controller\CommercialStatusAnalysisController::class, 'offers'], ['offers.view','offers.analytics']);
$router->get('/admin/tenders/analysis/kunden.xlsx', [\App\Http\Controller\CommercialStatusAnalysisController::class, 'exportTenderCustomers'], ['tenders.view','tenders.analytics']);
$router->get('/admin/tenders/analysis/kategorien.xlsx', [\App\Http\Controller\CommercialStatusAnalysisController::class, 'exportTenderCategories'], ['tenders.view','tenders.analytics']);
$router->get('/admin/settings/tender-categories', [\App\Http\Controller\TenderCategorySettingsController::class, 'index'], ['tenders.view','offers.templates']);
$router->post('/admin/settings/tender-categories', [\App\Http\Controller\TenderCategorySettingsController::class, 'index'], ['tenders.view','tenders.edit','offers.templates']);
$router->get('/admin/tenders/analysis', [\App\Http\Controller\CommercialStatusAnalysisController::class, 'tenders'], ['tenders.view','tenders.analytics']);
$router->get('/admin/offers', [\App\Http\Controller\OfferReadController::class, 'index'], Router::LOGIN);
$router->post('/admin/offers/assign-default-sales', [OfferController::class, 'assignDefaultSalesContacts'], 'offers.edit');
$router->get('/angebot/contact-photo', [PublicOfferAssetController::class, 'contactPhoto'], Router::PUBLIC);
$router->get('/angebot/download', [PublicOfferAssetController::class, 'download'], Router::PUBLIC);
$router->get('/admin/offers/show', [\App\Http\Controller\OfferReadController::class, 'show'], Router::LOGIN);
$router->get('/admin/offers/approval', [OfferController::class, 'approval'], 'offers.edit');
$router->get('/admin/offers/pdf', [OfferController::class, 'pdf'], 'offers.view');
$router->get('/admin/offers/pdf-archives', [\App\Http\Controller\TenantOfferArchiveController::class, 'index'], 'offers.view');
$router->get('/admin/offers/download-log', [OfferController::class, 'downloadLog'], 'offers.view');
$router->get('/admin/offers/documents', [OfferController::class, 'documents'], 'offers.view');
$router->get('/admin/offers/send-mail', [OfferController::class, 'sendMail'], 'offers.mail');
$router->post('/admin/offers/send-mail', [OfferController::class, 'sendMail'], 'offers.mail');
$router->get('/admin/offers/send-link-mail', [OfferController::class, 'sendLinkMail'], 'offers.mail');
$router->post('/admin/offers/send-link-mail', [OfferController::class, 'sendLinkMail'], 'offers.mail');
$router->get('/admin/offers/freight-pdf-check', [OfferController::class, 'freightPdfCheck'], 'offers.view');
$router->post('/admin/offers/freight-pdf-check', [OfferController::class, 'freightPdfCheck'], 'offers.view');
$router->get('/admin/offers/load-block-check', [OfferController::class, 'loadBlockCheck'], 'offers.edit');
$router->get('/admin/offers/contact-asset', [OfferController::class, 'contactAsset'], 'offers.view');
$router->get('/admin/offers/customer-search', [\App\Http\Controller\TenantOfferLookupController::class, 'customers'], 'offers.edit');
$router->get('/admin/offers/contact-search', [\App\Http\Controller\TenantOfferLookupController::class, 'contacts'], 'offers.edit');
$router->get('/admin/offers/address-search', [\App\Http\Controller\TenantOfferLookupController::class, 'addresses'], 'offers.edit');
$router->post('/admin/offers/status-update', [\App\Http\Controller\TenantOfferStatusController::class, 'update'], Router::LOGIN);
$router->get('/admin/tenders/sales-potential', [\App\Http\Controller\TenderSalesPotentialController::class, 'edit'], ['tenders.view','tenders.edit','tenders.sales_potential']);
$router->post('/admin/tenders/sales-potential', [\App\Http\Controller\TenderSalesPotentialController::class, 'edit'], ['tenders.view','tenders.edit','tenders.sales_potential']);
$router->get('/admin/offers/sales-potential', [\App\Http\Controller\OfferSalesPotentialController::class, 'edit'], ['offers.view','offers.edit','offers.sales_potential']);
$router->post('/admin/offers/sales-potential', [\App\Http\Controller\OfferSalesPotentialController::class, 'edit'], ['offers.view','offers.edit','offers.sales_potential']);
$router->post('/admin/offers/operational-data', [OfferController::class, 'operationalDataUpdate'], 'offers.edit');
$router->post('/admin/offers/approval/request', [OfferController::class, 'approvalRequest'], 'offers.edit');
$router->post('/admin/offers/approval/approve', [OfferController::class, 'approvalApprove'], 'offers.edit');
$router->post('/admin/offers/approval/reject', [OfferController::class, 'approvalReject'], 'offers.edit');
$router->get('/admin/offers/duplicate', [\App\Http\Controller\TenantOfferCloneController::class, 'duplicate'], 'offers.edit');
$router->post('/admin/offers/duplicate', [\App\Http\Controller\TenantOfferCloneController::class, 'duplicate'], 'offers.edit');
$router->get('/admin/offers/reuse-logistics', [OfferController::class, 'reuseLogistics'], 'offers.edit');
$router->post('/admin/offers/reuse-logistics', [OfferController::class, 'reuseLogistics'], 'offers.edit');
$router->get('/admin/offers/reuse-logistics-targets', [OfferController::class, 'reuseLogisticsTargets'], 'offers.edit');
$router->get('/admin/offers/create-version', [\App\Http\Controller\TenantOfferCloneController::class, 'version'], 'offers.edit');
$router->post('/admin/offers/create-version', [\App\Http\Controller\TenantOfferCloneController::class, 'version'], 'offers.edit');
$router->post('/admin/offers/hide', [\App\Http\Controller\TenantOfferTrashController::class, 'hide'], Router::LOGIN);
$router->post('/admin/offers/restore', [\App\Http\Controller\TenantOfferTrashController::class, 'restore'], Router::LOGIN);
$router->post('/admin/offers/blocks-finish-all', [OfferController::class, 'blocksFinishAll'], 'offers.edit');
$router->get('/admin/offers/customer-contact/create', [OfferController::class, 'customerContactCreate'], 'offers.edit');
$router->post('/admin/offers/customer-contact/create', [OfferController::class, 'customerContactCreate'], 'offers.edit');
$router->get('/admin/offers/customer-internal-note', [\App\Http\Controller\TenantOfferLookupController::class, 'note'], 'customers.view');
$router->post('/admin/offers/comment-create', [\App\Http\Controller\TenantOfferCommentController::class, 'create'], Router::LOGIN);
$router->post('/admin/offers/note-create', [OfferController::class, 'noteCreate'], 'offers.edit');
$router->post('/admin/offers/load-block-group', [OfferController::class, 'loadBlockGroup'], 'offers.edit');
$router->get('/admin/offers/load-block', [OfferController::class, 'loadBlock'], 'offers.edit');
$router->post('/admin/offers/load-block', [OfferController::class, 'loadBlock'], 'offers.edit');
$router->get('/admin/offers/ensure-default-blocks', [OfferController::class, 'ensureDefaultBlocks'], 'offers.edit');
$router->get('/admin/offers/remove-block', [OfferController::class, 'removeBlock'], 'offers.edit');
$router->post('/admin/offers/clear-blocks', [OfferController::class, 'clearBlocks'], 'offers.edit');
$router->get('/admin/offers/renumber-blocks', [OfferController::class, 'renumberBlocks'], 'offers.edit');
$router->post('/admin/offers/renumber-blocks', [OfferController::class, 'renumberBlocks'], 'offers.edit');
$router->get('/admin/offers/move-block', [OfferController::class, 'moveBlock'], 'offers.edit');
$router->post('/admin/offers/move-block', [OfferController::class, 'moveBlock'], 'offers.edit');
$router->post('/admin/offers/load-block-template', [OfferController::class, 'loadBlockTemplate'], 'offers.edit');
$router->get('/admin/offers/source-mail-attach', [OfferController::class, 'sourceMailAttach'], 'offers.edit');
$router->get('/admin/offers/source-mail-download', [OfferController::class, 'sourceMailDownload'], 'offers.view');
$router->get('/admin/offers/lead-document-download', [OfferController::class, 'leadDocumentDownload'], 'offers.view');
$router->post('/admin/offers/related-document-delete', [OfferController::class, 'relatedDocumentDelete'], 'offers.edit');
$router->get('/admin/offers/pdf-download', [OfferController::class, 'pdfDownload'], 'offers.view');
$router->get('/admin/offers/pdf-archive-download', [\App\Http\Controller\TenantOfferArchiveController::class, 'download'], 'offers.view');
$router->get('/admin/offers/cooperation-create', [OfferController::class, 'cooperationCreate'], 'offers.edit');
$router->post('/admin/offers/cooperation-create', [OfferController::class, 'cooperationCreate'], 'offers.edit');
$router->get('/admin/offers/cooperation-pdf', [OfferController::class, 'cooperationPdf'], 'offers.view');
$router->post('/admin/offers/cooperation-delete', [OfferController::class, 'cooperationDelete'], 'offers.edit');
$router->get('/admin/offers/send-internal-mail', [OfferController::class, 'sendInternalMail'], 'offers.mail');
$router->post('/admin/offers/send-internal-mail', [OfferController::class, 'sendInternalMail'], 'offers.mail');
$router->get('/angebot', [\App\Http\Controller\OfferPortalController::class, 'index'], Router::PUBLIC);
$router->post('/angebot', [\App\Http\Controller\OfferPortalController::class, 'index'], Router::PUBLIC);
$router->get('/admin/offers/trash', [\App\Http\Controller\TenantOfferTrashController::class, 'index'], Router::LOGIN);
$router->get('/admin/offers/price-requests', [OfferController::class, 'priceRequests'], 'offers.view');
$router->get('/admin/offers/price-requests/create', [OfferController::class, 'priceRequestCreate'], 'offers.edit');
$router->get('/admin/offers/price-requests/edit', [OfferController::class, 'priceRequestEdit'], 'offers.edit');
$router->get('/admin/offers/price-requests/show', [OfferController::class, 'priceRequestShow'], 'offers.view');
$router->get('/admin/offers/price-requests/reject', [OfferController::class, 'priceRequestReject'], 'offers.edit');
$router->post('/admin/offers/price-requests/reject', [OfferController::class, 'priceRequestReject'], 'offers.edit');
$router->get('/admin/offers/price-requests/search-for-spot', [OfferController::class, 'priceRequestSearchForSpot'], 'offers.edit');
$router->post('/admin/offers/price-requests/create-save', [OfferController::class, 'priceRequestCreateSave'], 'offers.edit');
$router->get('/admin/offers/price-requests/customer-master-address', [OfferController::class, 'priceRequestCustomerMasterAddress'], 'offers.view');
$router->post('/admin/offers/price-requests/update', [OfferController::class, 'priceRequestUpdate'], 'offers.edit');
$router->post('/admin/offers/price-requests/respond', [OfferController::class, 'priceRequestRespond'], 'offers.edit');
$router->post('/admin/offers/price-requests/delete', [OfferController::class, 'priceRequestDelete'], 'offers.edit');
$router->post('/admin/offers/price-requests/apply-to-spot-block', [OfferController::class, 'priceRequestApplyToSpotBlock'], 'offers.edit');
$router->post('/admin/offers/price-requests/unlock', [OfferController::class, 'priceRequestUnlock'], 'offers.edit');
$router->get('/admin/offers/create', [\App\Http\Controller\TenantOfferFormController::class, 'create'], 'offers.edit');
$router->post('/admin/offers/create', [\App\Http\Controller\TenantOfferFormController::class, 'create'], 'offers.edit');
$router->get('/admin/offers/edit', [\App\Http\Controller\TenantOfferFormController::class, 'edit'], 'offers.edit');
$router->post('/admin/offers/edit', [\App\Http\Controller\TenantOfferFormController::class, 'edit'], 'offers.edit');
$router->get('/admin/offers/block-edit', [OfferController::class, 'blockEdit'], 'offers.edit');
$router->post('/admin/offers/block-edit', [OfferController::class, 'blockEdit'], 'offers.edit');
$router->get('/admin/offers/cooperations', [OfferController::class, 'cooperations'], 'offers.view');
$router->get('/admin/settings/offers', [OfferSettingsController::class, 'index'], 'offers.templates');
$router->get('/admin/settings/weight-classes', [OfferSettingsController::class, 'weightClasses'], 'offers.tariffs');
$router->post('/admin/settings/weight-classes', [OfferSettingsController::class, 'weightClasses'], 'offers.tariffs');
$router->get('/admin/settings/country-regions', [OfferSettingsController::class, 'countryRegions'], 'offers.tariffs');
$router->post('/admin/settings/country-regions', [OfferSettingsController::class, 'countryRegions'], 'offers.tariffs');
$router->get('/admin/settings/global-variables', [OfferSettingsController::class, 'globalVariables'], 'offers.templates');
$router->post('/admin/settings/global-variables', [OfferSettingsController::class, 'globalVariables'], 'offers.templates');
$router->get('/admin/settings/warehouse-logistics', [OfferSettingsController::class, 'warehouseLogistics'], 'settings.manage');
$router->post('/admin/settings/warehouse-logistics', [OfferSettingsController::class, 'warehouseLogistics'], 'settings.manage');
$router->get('/admin/settings/offer-validation', [OfferSettingsController::class, 'offerValidation'], 'settings.view');
$router->post('/admin/settings/offer-validation', [OfferSettingsController::class, 'offerValidation'], 'settings.edit');
$router->get('/admin/settings/package-sizes', [OfferSettingsController::class, 'packageSizes'], 'offers.tariffs');
$router->post('/admin/settings/package-sizes', [OfferSettingsController::class, 'packageSizes'], 'offers.tariffs');
$router->get('/admin/settings/sectors', [OfferSettingsController::class, 'sectors'], 'offers.blocks');
$router->post('/admin/settings/sectors', [OfferSettingsController::class, 'sectors'], 'offers.blocks');
$router->get('/admin/settings/service-categories', [OfferSettingsController::class, 'serviceCategories'], 'offers.services');
$router->post('/admin/settings/service-categories', [OfferSettingsController::class, 'serviceCategories'], 'offers.services');
$router->get('/admin/settings/offer-statuses', [OfferSettingsController::class, 'offerStatuses'], 'offers.templates');
$router->post('/admin/settings/offer-statuses', [OfferSettingsController::class, 'offerStatuses'], 'offers.templates');
$router->get('/admin/settings/freight-costs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/admin/settings/freight-costs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/admin/settings/text-templates', [OfferSettingsController::class, 'textTemplates'], 'offers.templates');
$router->post('/admin/settings/text-templates', [OfferSettingsController::class, 'textTemplates'], 'offers.templates');
$router->get('/admin/settings/intermodal/proposal', [\App\Http\Controller\IntermodalSettingsController::class, 'proposal'], 'offers.templates');
$router->get('/admin/settings/intermodal/template', [\App\Http\Controller\IntermodalSettingsController::class, 'template'], 'offers.templates');
$router->get('/admin/settings/intermodal', [\App\Http\Controller\IntermodalSettingsController::class, 'index'], 'offers.templates');
$router->post('/admin/settings/intermodal', [\App\Http\Controller\IntermodalSettingsController::class, 'index'], 'offers.templates');
$router->get('/admin/settings/intermodal-terminals', [OfferSettingsController::class, 'intermodalTerminals'], 'offers.templates');
$router->post('/admin/settings/intermodal-terminals', [OfferSettingsController::class, 'intermodalTerminals'], 'offers.templates');
$router->get('/admin/settings/offer-structure', [OfferSettingsController::class, 'offerStructure'], 'settings.view');
$router->post('/admin/settings/offer-structure', [OfferSettingsController::class, 'offerStructure'], 'settings.edit');
$router->get('/admin/settings/zone-models', [OfferSettingsController::class, 'zoneModels'], 'offers.tariffs');
$router->post('/admin/settings/zone-models', [OfferSettingsController::class, 'zoneModels'], 'offers.tariffs');
$router->get('/admin/settings/zone-model-import', [OfferSettingsController::class, 'zoneModelImport'], 'offers.tariffs');
$router->post('/admin/settings/zone-model-import', [OfferSettingsController::class, 'zoneModelImport'], 'offers.tariffs');

$router->get('/admin/tenders/portals', [\App\Http\Controller\TenderPortalController::class, 'index'], 'tenders.view');
$router->post('/admin/tenders/portals', [\App\Http\Controller\TenderPortalController::class, 'index'], ['tenders.view','tenders.edit']);
$router->get('/admin/tenders/portals/customers', [\App\Http\Controller\TenderPortalController::class, 'customers'], 'tenders.view');
$router->post('/admin/tenders/portals/login', [\App\Http\Controller\TenderPortalController::class, 'login'], ['tenders.view','tenders.edit']);
$router->post('/admin/tenders/portals/credentials', [\App\Http\Controller\TenderPortalController::class, 'credentials'], ['tenders.view','tenders.credentials.reveal']);
$router->get('/cron/tender-portal-reminders', [SystemCronController::class, 'tenderPortalReminders'], Router::PUBLIC);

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
    '/admin/tenders/note-image' => 'noteImage',
    '/admin/tenders/note-edit' => 'noteEdit',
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
    '/admin/tenders/note-image'=>'tenders.view',
    '/admin/tenders/note-edit'=>'tenders.edit',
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
    '/admin/tenders/note-create' => 'noteCreate',
    '/admin/tenders/note-update' => 'noteUpdate',
    '/admin/tenders/note-delete' => 'noteDelete',
    '/admin/tenders/note-image-upload' => 'noteImageUpload',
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
    '/admin/tenders/note-create'=>'tenders.edit', '/admin/tenders/note-update'=>'tenders.edit',
    '/admin/tenders/note-delete'=>'tenders.edit',
    '/admin/tenders/note-image-upload'=>'tenders.edit',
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

$router->get('/admin/revenue', [RevenueController::class, 'overview'], 'revenue.view');
$router->get('/admin/revenue/overview', [RevenueController::class, 'overview'], 'revenue.view');
$router->get('/admin/revenue/bookings', [RevenueController::class, 'bookings'], 'revenue.view');
$router->get('/admin/revenue/bookings/show', [RevenueController::class, 'bookingShow'], 'revenue.view');
$router->get('/admin/revenue/mappings', [RevenueController::class, 'mappings'], 'revenue.manage');
$router->get('/admin/revenue/mapping-edit', [RevenueController::class, 'mappingEdit'], 'revenue.manage');
$router->get('/admin/revenue/mapping-save', [RevenueController::class, 'mappingSave'], 'revenue.manage');
$router->post('/admin/revenue/mapping-save', [RevenueController::class, 'mappingSave'], 'revenue.manage');
$router->get('/admin/revenue/customer-mappings', [RevenueController::class, 'customerMappings'], 'revenue.manage');
$router->get('/admin/revenue/customer-mapping-save', [RevenueController::class, 'customerMappingSave'], 'revenue.manage');
$router->post('/admin/revenue/customer-mapping-save', [RevenueController::class, 'customerMappingSave'], 'revenue.manage');
$router->get('/admin/revenue/customer-mapping-disable', [RevenueController::class, 'customerMappingDisable'], 'revenue.manage');
$router->post('/admin/revenue/customer-mapping-disable', [RevenueController::class, 'customerMappingDisable'], 'revenue.manage');
$router->get('/admin/revenue/customer-search', [RevenueController::class, 'customerSearch'], 'revenue.view');
$router->get('/admin/revenue/customer-addresses', [RevenueController::class, 'customerAddresses'], 'revenue.view');

return $router;
