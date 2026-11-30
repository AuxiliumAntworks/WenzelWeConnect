<?php

use App\Http\Controller\StructureCheckController;
use App\Http\Controller\ExcelComparisonController;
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
use App\Http\Controller\TenantCompanyContactController;
use App\Http\Controller\CommunicationSettingsController;
use App\Http\Controller\ContactSettingsController;
use App\Http\Controller\DashboardController;
use App\Http\Controller\DashboardGreetingController;
use App\Http\Controller\RouteDistanceController;
use App\Http\Controller\DesignPatternController;
use App\Http\Controller\DesignSettingsController;
use App\Http\Controller\DesignSystemController;
use App\Http\Controller\LeadController;
use App\Http\Controller\LeadIntroductionController;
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
use App\Http\Controller\MailSettingsController;
use App\Http\Controller\MailTemplateSettingsController;
use App\Http\Controller\MonthlyVatCheckActionController;
use App\Http\Controller\NewsletterController;
use App\Http\Controller\TenantNewsletterPolicyController;
use App\Http\Controller\OfferBlockTemplateController;
use App\Http\Controller\OfferController;
use App\Http\Controller\PriceRequestConversationController;
use App\Http\Controller\OfferFreightSnapshotRecoveryController;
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
    // Public proof lookup; no login, download capability or customer record access.
$router->get('/check', [\App\Http\Controller\AuthenticityController::class, 'show'], Router::PUBLIC, true);
$router->post('/check/verify', [\App\Http\Controller\AuthenticityController::class, 'verify'], Router::PUBLIC, true);

}

// Fallback when the host forwards nested signature URLs to public/index.php.
$router->get('/signatur/logo', [BrandAssetController::class, 'loginLogo'], Router::PUBLIC);
$router->get('/signatur/robots.txt', [\App\Http\Controller\SignatureContactController::class, 'robots'], Router::PUBLIC);
$router->get('/signatur', [\App\Http\Controller\SignatureContactController::class, 'showMounted'], Router::PUBLIC);
$router->get('/signatur/*', [\App\Http\Controller\SignatureContactController::class, 'showMounted'], Router::PUBLIC);

// Read-only imprint for the current authorized workspace; no arbitrary tenant parameter.
$router->get('/system/impressum', [\App\Http\Controller\ImprintController::class, 'index'], Router::LOGIN, true);

// News: login/device middleware plus live Sysadmin/tenant checks in controller and services.
$router->get('/system/news', [\App\Http\Controller\NewsController::class, 'index'], Router::LOGIN);
$router->get('/system/news/manage', [\App\Http\Controller\NewsController::class, 'manage'], Router::LOGIN);
$router->get('/system/news/edit', [\App\Http\Controller\NewsController::class, 'edit'], Router::LOGIN);
$router->get('/system/news/show', [\App\Http\Controller\NewsController::class, 'show'], Router::LOGIN);
$router->get('/system/news/image', [\App\Http\Controller\NewsController::class, 'image'], Router::LOGIN);
$router->post('/system/news/save', [\App\Http\Controller\NewsController::class, 'save'], Router::LOGIN);
$router->post('/system/news/image-upload', [\App\Http\Controller\NewsController::class, 'upload'], Router::LOGIN);

// SMS: controller enforces live tenant, user grants and signed form contexts.
$router->get('/system/tools/sms', [\App\Http\Controller\SmsController::class, 'index'], Router::LOGIN);
$router->post('/system/tools/sms', [\App\Http\Controller\SmsController::class, 'index'], Router::LOGIN);
$router->get('/system/tools/sms/search', [\App\Http\Controller\SmsController::class, 'search'], Router::LOGIN);
$router->get('/system/settings/sms', [\App\Http\Controller\SmsController::class, 'settings'], Router::LOGIN);
$router->post('/system/settings/sms', [\App\Http\Controller\SmsController::class, 'settings'], Router::LOGIN);
$router->post('/system/users/sms-permissions', [\App\Http\Controller\SmsController::class, 'userPermissions'], Router::LOGIN);

$router->post('/system/users/notification-preferences', [\App\Http\Controller\UserNotificationSettingsController::class, 'save'], 'users.manage');
$router->get('/system/settings/tenant-rights', [\App\Http\Controller\TenantAdministrationController::class, 'index'], Router::LOGIN);
$router->get('/system/tenant-home', [\App\Http\Controller\TenantWorkspaceController::class, 'index'], Router::LOGIN);
$router->post('/system/tenant-switch', [\App\Http\Controller\TenantWorkspaceController::class, 'index'], Router::LOGIN);
$router->get('/system/settings/tenant-operations', [\App\Http\Controller\TenantOperationSettingsController::class, 'index'], Router::LOGIN);
$router->post('/system/settings/tenant-operations', [\App\Http\Controller\TenantOperationSettingsController::class, 'index'], Router::LOGIN);
$router->get('/system/settings/tenant-operations/oauth/start', [\App\Http\Controller\TenantM365ConnectionController::class, 'start'], Router::LOGIN);
$router->get('/system/settings/tenant-operations/oauth/callback', [\App\Http\Controller\TenantM365ConnectionController::class, 'callback'], Router::LOGIN);
$router->post('/system/settings/tenant-operations/oauth/disconnect', [\App\Http\Controller\TenantM365ConnectionController::class, 'disconnect'], Router::LOGIN);
$router->get('/system/settings/tenant-menu', [\App\Http\Controller\TenantMenuController::class, 'index'], Router::LOGIN);
$router->post('/system/settings/tenant-menu', [\App\Http\Controller\TenantMenuController::class, 'index'], Router::LOGIN);
$router->get('/system/settings/tenant-design', [\App\Http\Controller\TenantDesignController::class, 'index'], Router::LOGIN);
$router->post('/system/settings/tenant-design', [\App\Http\Controller\TenantDesignController::class, 'index'], Router::LOGIN);
$router->get('/system/settings/tenant-memberships', [\App\Http\Controller\TenantMembershipController::class, 'index'], Router::LOGIN);
$router->post('/system/settings/tenant-memberships', [\App\Http\Controller\TenantMembershipController::class, 'index'], Router::LOGIN);
$router->get('/system/settings/tenants', [\App\Http\Controller\TenantRegistryController::class, 'index'], Router::LOGIN);
$router->post('/system/settings/tenants', [\App\Http\Controller\TenantRegistryController::class, 'index'], Router::LOGIN);
$router->get('/system/settings/tenant-releases', [\App\Http\Controller\TenantAreaReleaseController::class, 'index'], Router::LOGIN);
$router->post('/system/settings/tenant-releases', [\App\Http\Controller\TenantAreaReleaseController::class, 'index'], Router::LOGIN);
$router->get('/system/tenant-actions', [\App\Http\Controller\TenantActionController::class, 'index'], Router::LOGIN);
$router->post('/system/tenant-actions', [\App\Http\Controller\TenantActionController::class, 'index'], Router::LOGIN);
$router->get('/system/tenant-offer-settings', [\App\Http\Controller\OfferScopeSettingsController::class, 'index'], Router::LOGIN);
$router->post('/system/tenant-offer-settings', [\App\Http\Controller\OfferScopeSettingsController::class, 'index'], Router::LOGIN);
$router->get('/system/tenant-offers', [\App\Http\Controller\TenantOfferController::class, 'index'], Router::LOGIN);
$router->get('/system/tenant-role-actions', [\App\Http\Controller\OfferRoleDraftController::class, 'index'], Router::LOGIN);
$router->post('/system/tenant-role-actions', [\App\Http\Controller\OfferRoleDraftController::class, 'index'], Router::LOGIN);
$router->get('/system/tenant-permissions', [\App\Http\Controller\TenantPermissionController::class, 'index'], Router::LOGIN);
$router->post('/system/tenant-permissions', [\App\Http\Controller\TenantPermissionController::class, 'index'], Router::LOGIN);
$router->post('/system/users/sales-assignment-access', [\App\Http\Controller\SalesAssignmentController::class, 'userSettings'], [Router::SUPERADMIN, 'users.manage']);
// Decision Z2 (26.11.2026): sales assignment requests per tenant (customers area).
$router->get('/system/sales-assignment-requests', [\App\Http\Controller\SalesAssignmentController::class, 'review'], Router::LOGIN, tenantReady: true);
$router->post('/system/sales-assignment-requests', [\App\Http\Controller\SalesAssignmentController::class, 'review'], Router::LOGIN, tenantReady: true);
$router->get('/system/sales-assignment-requests/create', [\App\Http\Controller\SalesAssignmentController::class, 'request'], Router::LOGIN, tenantReady: true);
$router->post('/system/sales-assignment-requests/create', [\App\Http\Controller\SalesAssignmentController::class, 'request'], Router::LOGIN, tenantReady: true);
$router->get('/system/settings/sales-assignments', [\App\Http\Controller\SalesAssignmentController::class, 'settings'], Router::SUPERADMIN);
$router->post('/system/settings/sales-assignments', [\App\Http\Controller\SalesAssignmentController::class, 'settings'], Router::SUPERADMIN);

$router->get('/robots.txt', [PublicAssetController::class, 'robots'], Router::PUBLIC);
$router->get('/storage/fonts/*', [PublicAssetController::class, 'font'], Router::PUBLIC);

$router->get('/anfrage', [PublicRequestController::class, 'form'], Router::PUBLIC);
// Customer-code authenticated document orders; controller revalidates every action.
$router->get('/transportauftrag', [\App\Http\Controller\TransportOrderController::class, 'form'], Router::PUBLIC);
$router->post('/transportauftrag/upload', [\App\Http\Controller\TransportOrderController::class, 'upload'], Router::PUBLIC);
$router->post('/transportauftrag/remove', [\App\Http\Controller\TransportOrderController::class, 'remove'], Router::PUBLIC);
$router->post('/transportauftrag/submit', [\App\Http\Controller\TransportOrderController::class, 'submit'], Router::PUBLIC);
$router->get('/transportauftrag/document', [\App\Http\Controller\TransportOrderController::class, 'document'], Router::PUBLIC);

$router->get('/system/transport-requests/create', [\App\Http\Controller\InternalTransportRequestController::class, 'create'], ['customers.view','customers.edit','offers.mail']);
$router->post('/system/transport-requests/create', [\App\Http\Controller\InternalTransportRequestController::class, 'create'], ['customers.view','customers.edit','offers.mail']);
$router->get('/system/transport-requests/customers', [\App\Http\Controller\InternalTransportRequestController::class, 'customers'], ['customers.view','customers.edit','offers.mail']);
$router->post('/anfrage', [PublicRequestController::class, 'form'], Router::PUBLIC);
$router->get('/request', [PublicRequestController::class, 'form'], Router::PUBLIC);
$router->post('/request', [PublicRequestController::class, 'form'], Router::PUBLIC);
$router->post('/anfrage/uid-check', [PublicRequestController::class, 'uidCheck'], Router::PUBLIC);
$router->post('/request/uid-check', [PublicRequestController::class, 'uidCheck'], Router::PUBLIC);

$router->post('/system/improvement-suggestions/create', [ImprovementSuggestionController::class, 'create'], Router::LOGIN);
$router->get('/system/settings/improvement-suggestions/screenshot', [ImprovementSuggestionController::class, 'screenshot'], Router::LOGIN);
$router->get('/system/settings/improvement-suggestions/reply-image', [ImprovementSuggestionController::class, 'replyImage'], 'settings.view');

$router->get('/system/login/microsoft/start', [AuthenticationController::class, 'microsoftStart'], Router::PUBLIC);
$router->get('/system/login/microsoft/callback', [AuthenticationController::class, 'microsoftCallback'], Router::PUBLIC);
// Physical authentication handlers retain their existing CSRF, throttle and session checks.
foreach (['/system/login'=>'login', '/system/login/password'=>'password', '/system/2fa'=>'twoFactor', '/system/device-verify'=>'deviceVerify', '/system/browser-test-access'=>'browserTestAccess'] as $authPath => $authMethod) {
    $router->get($authPath, [\App\Http\Controller\DirectAuthenticationController::class, $authMethod], Router::PUBLIC);
    $router->post($authPath, [\App\Http\Controller\DirectAuthenticationController::class, $authMethod], Router::PUBLIC);
}
$router->get('/system/logout', [AuthenticationController::class, 'logout'], Router::LOGIN);
$router->get('/system/login/invite', [AuthenticationController::class, 'inviteLogin'], Router::PUBLIC);
$router->post('/system/login/invite', [AuthenticationController::class, 'inviteLogin'], Router::PUBLIC);
// Device requests: authenticated applicant; live Sysadmin authority is checked in controller and transaction.
$router->get('/system/login/device-request', [\App\Http\Controller\DeviceRegistrationRequestController::class, 'start'], Router::PUBLIC);
$router->get('/system/device-requests/new', [\App\Http\Controller\DeviceRegistrationRequestController::class, 'create'], Router::LOGIN);
$router->post('/system/device-requests/new', [\App\Http\Controller\DeviceRegistrationRequestController::class, 'create'], Router::LOGIN);
$router->get('/system/users/device-requests', [\App\Http\Controller\DeviceRegistrationRequestController::class, 'index'], Router::LOGIN);
$router->post('/system/users/device-requests', [\App\Http\Controller\DeviceRegistrationRequestController::class, 'index'], Router::LOGIN);
$router->get('/system/device-pairing', [AuthenticationController::class, 'devicePairing'], Router::PUBLIC);
$router->post('/system/device-pairing', [AuthenticationController::class, 'devicePairing'], Router::PUBLIC);

$router->post('/system/system/debug-mode', [SystemRuntimeController::class, 'debugMode'], Router::LOGIN);
$router->get('/system/system/build-check', [SystemRuntimeController::class, 'buildCheck'], Router::LOGIN);
$router->post('/system/system/build-check', [SystemRuntimeController::class, 'buildCheck'], Router::LOGIN);
$router->get('/system/system/offer-freight-snapshot-check', [OfferFreightSnapshotRecoveryController::class, 'index'], Router::LOGIN);
$router->get('/system/system/impersonate', [SystemRuntimeController::class, 'impersonate'], Router::SUPERADMIN);
$router->post('/system/system/impersonate', [SystemRuntimeController::class, 'impersonate'], Router::SUPERADMIN);
$router->get('/system/system/impersonate/stop', [SystemRuntimeController::class, 'stopImpersonation'], Router::LOGIN);

$router->get('/system/view-settings', [\App\Http\Controller\UserViewSettingsController::class, 'index'], Router::LOGIN);
$router->post('/system/view-settings', [\App\Http\Controller\UserViewSettingsController::class, 'index'], Router::LOGIN);

$router->get('/system/profile/microsoft-photo', [UserAdministrationController::class, 'microsoftPhoto'], Router::LOGIN);
$router->get('/system/profile', [UserAdministrationController::class, 'profile'], Router::LOGIN);
$router->post('/system/profile', [UserAdministrationController::class, 'profile'], Router::LOGIN);
// Verknüpfte Mandantenkonten (Nutzerauftrag 09.11.2026): jedes Konto nur für sich selbst; kein Zugang über die Verknüpfung.
$router->post('/system/account-links/start', [\App\Http\Controller\AccountLinkController::class, 'start'], Router::LOGIN);
$router->get('/system/account-links/confirm', [\App\Http\Controller\AccountLinkController::class, 'confirm'], Router::LOGIN);
$router->post('/system/account-links/confirm', [\App\Http\Controller\AccountLinkController::class, 'confirm'], Router::LOGIN);
$router->post('/system/account-links/unlink', [\App\Http\Controller\AccountLinkController::class, 'unlink'], Router::LOGIN);
$router->get('/system/account-links/open', [\App\Http\Controller\AccountLinkController::class, 'open'], Router::PUBLIC);
$router->get('/system/users/invite', [UserAdministrationController::class, 'invite'], 'users.manage');
$router->post('/system/users/invite', [UserAdministrationController::class, 'invite'], 'users.manage');
$router->get('/system/users/reassign-records', [UserAdministrationController::class, 'reassignRecords'], 'users.manage');
$router->post('/system/users/reassign-records', [UserAdministrationController::class, 'reassignRecords'], 'users.manage');
$router->get('/system/users/edit', [UserAdministrationController::class, 'edit'], 'users.manage');
$router->post('/system/users/edit', [UserAdministrationController::class, 'edit'], 'users.manage');
$router->get('/system/users/microsoft-assignment-catalog', [UserAdministrationController::class, 'microsoftAssignmentCatalog'], 'users.manage');
$router->post('/system/users/microsoft-assignment-catalog', [UserAdministrationController::class, 'provisionMicrosoftCalendars'], 'users.manage');
$router->get('/system/roles/edit', [UserAdministrationController::class, 'editRole'], 'users.manage');
$router->post('/system/roles/edit', [UserAdministrationController::class, 'editRole'], 'users.manage');

$router->get('/system/help/context', [HelpController::class, 'context'], Router::LOGIN);
$router->get('/system/help/asset', [HelpController::class, 'asset'], Router::LOGIN);
$router->get('/system/help/article', [HelpController::class, 'article'], Router::LOGIN);
$router->get('/system/help', [HelpController::class, 'index'], Router::LOGIN);

$router->get('/system/settings/monthly-vat-check/report', [DataMaintenanceController::class, 'monthlyVatReport'], Router::SUPERADMIN);
$router->get('/system/vat-checks/report', [DataMaintenanceController::class, 'monthlyVatReport'], Router::SUPERADMIN);
$router->post('/system/system/address0-bmd-import-process', [DataMaintenanceController::class, 'address0BmdImport'], Router::SUPERADMIN);

$router->get('/cron/backup-report', [BackupReportController::class, 'send'], Router::PUBLIC);
$router->get('/asset/login-logo', [BrandAssetController::class, 'loginLogo'], Router::PUBLIC);
$router->get('/asset/public-logo', [BrandAssetController::class, 'publicLogo'], Router::PUBLIC);
$router->get('/asset/public-logo-dark', [BrandAssetController::class, 'publicLogoDark'], Router::PUBLIC);
$router->get('/asset/portal-logo', [BrandAssetController::class, 'portalLogo'], Router::PUBLIC);
$router->get('/asset/mail-header-logo', [\App\Http\Controller\MailHeaderLogoController::class, 'show'], Router::PUBLIC);
$router->get('/asset/mail-logo', [BrandAssetController::class, 'mailLogo'], Router::PUBLIC);
$router->get('/asset/favicon', [BrandAssetController::class, 'favicon'], Router::PUBLIC);
$router->get('/favicon.ico', [BrandAssetController::class, 'favicon'], Router::PUBLIC);
$router->get('/asset/login-background', [BrandAssetController::class, 'loginBackground'], Router::PUBLIC);
$router->get('/system/asset', [BrandAssetController::class, 'adminAsset'], Router::LOGIN);
$router->get('/cron/shippingnet-companies', [SystemCronController::class, 'shippingnetCompanies'], Router::PUBLIC);
$router->get('/cron/shippingnet-companies/index.php', [SystemCronController::class, 'shippingnetCompanies'], Router::PUBLIC);
$router->get('/public/cron/shippingnet-companies/index.php', [SystemCronController::class, 'shippingnetCompanies'], Router::PUBLIC);
$router->get('/system/settings/shippingnet-companies', [ShippingnetAddressController::class, 'index'], Router::SUPERADMIN);
$router->post('/system/settings/shippingnet-companies', [ShippingnetAddressController::class, 'index'], Router::SUPERADMIN);
$router->get('/system/settings/shippingnet-companies/search', [ShippingnetAddressController::class, 'search'], Router::SUPERADMIN);
$router->get('/system/settings/shippingnet-companies/comparison', [ShippingnetAddressController::class, 'comparison'], Router::SUPERADMIN);
$router->post('/system/settings/shippingnet-companies/vies', [ShippingnetAddressController::class, 'vies'], Router::SUPERADMIN);
$router->post('/system/settings/shippingnet-companies/adopt-field', [ShippingnetAddressController::class, 'adoptField'], Router::SUPERADMIN);
$router->post('/system/settings/shippingnet-companies/decision', [\App\Http\Controller\ShippingnetDecisionController::class, 'handle'], Router::SUPERADMIN);
$router->get('/system/settings/shippingnet-companies/status', [ShippingnetAddressController::class, 'status'], Router::SUPERADMIN);
$router->get('/cron/shippingnet-companies-worker', [SystemCronController::class, 'shippingnetCompaniesWorker'], Router::PUBLIC);
$router->get('/system/settings/translogica-sync', [\App\Http\Controller\TranslogicaSyncController::class, 'index'], Router::SUPERADMIN);
$router->post('/system/settings/translogica-sync', [\App\Http\Controller\TranslogicaSyncController::class, 'index'], Router::SUPERADMIN);
$router->get('/system/settings/translogica-sync/status', [\App\Http\Controller\TranslogicaSyncController::class, 'status'], Router::SUPERADMIN);
$router->get('/system/settings/translogica-sync/vies-status', [\App\Http\Controller\TranslogicaSyncController::class, 'viesStatus'], Router::SUPERADMIN);
$router->get('/system/settings/translogica-sync/import-runs', [\App\Http\Controller\TranslogicaSyncController::class, 'importRuns'], Router::SUPERADMIN);
$router->get('/system/settings/translogica-sync/import-run', [\App\Http\Controller\TranslogicaSyncController::class, 'importRun'], Router::SUPERADMIN);
$router->get('/system/settings/translogica-sync/import-status', [\App\Http\Controller\TranslogicaSyncController::class, 'importStatus'], Router::SUPERADMIN);
$router->get('/cron/translogica-sync-worker', [SystemCronController::class, 'translogicaSyncWorker'], Router::PUBLIC);
$router->get('/cron/translogica-sync-worker/index.php', [SystemCronController::class, 'translogicaSyncWorker'], Router::PUBLIC);
$router->get('/public/cron/translogica-sync-worker/index.php', [SystemCronController::class, 'translogicaSyncWorker'], Router::PUBLIC);
$router->get('/cron/shippingnet-companies-worker/index.php', [SystemCronController::class, 'shippingnetCompaniesWorker'], Router::PUBLIC);
$router->get('/public/cron/shippingnet-companies-worker/index.php', [SystemCronController::class, 'shippingnetCompaniesWorker'], Router::PUBLIC);
$router->get('/cron/monthly-vat-check', [SystemCronController::class, 'monthlyVatCheck'], Router::PUBLIC);
$router->get('/cron/monthly-vat-check/index.php', [SystemCronController::class, 'monthlyVatCheck'], Router::PUBLIC);
$router->get('/public/cron/monthly-vat-check/index.php', [SystemCronController::class, 'monthlyVatCheck'], Router::PUBLIC);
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
$router->get('/system/settings/backups', [BackupSettingsController::class, 'index'], Router::SUPERADMIN);
$router->get('/system/settings/backups/logs', [BackupHistoryController::class, 'index'], Router::SUPERADMIN);
$router->post('/system/settings/backups', [BackupSettingsController::class, 'index'], Router::SUPERADMIN);


$router->get('/', [DashboardController::class, 'index'], Router::LOGIN);
$router->get('/system', [DashboardController::class, 'index'], Router::LOGIN);
$router->get('/system/tools/structure-check', [StructureCheckController::class, 'show'], 'system.view');
$router->get('/system/tools/customer-reconciliation', [CustomerReconciliationController::class, 'index'], 'customer_reconciliation.view');
$router->post('/system/tools/customer-reconciliation/upload', [CustomerReconciliationController::class, 'upload'], 'customer_reconciliation.run');
$router->get('/system/tools/customer-reconciliation/map', [CustomerReconciliationController::class, 'map'], 'customer_reconciliation.run');
$router->post('/system/tools/customer-reconciliation/analyze', [CustomerReconciliationController::class, 'analyze'], 'customer_reconciliation.run');
$router->get('/system/tools/customer-reconciliation/progress', [CustomerReconciliationController::class, 'progress'], 'customer_reconciliation.view');
$router->post('/system/tools/customer-reconciliation/process', [CustomerReconciliationController::class, 'process'], 'customer_reconciliation.run');
$router->get('/system/tools/customer-reconciliation/review', [CustomerReconciliationController::class, 'review'], 'customer_reconciliation.view');
$router->post('/system/tools/customer-reconciliation/apply', [CustomerReconciliationController::class, 'apply'], 'customer_reconciliation.run');
$router->get('/system/tools/customer-reconciliation/download', [CustomerReconciliationController::class, 'download'], 'customer_reconciliation.view');
$router->get('/system/settings/customer-tags', [CustomerTagController::class, 'index'], 'customer_tags.manage');
$router->post('/system/settings/customer-tags', [CustomerTagController::class, 'index'], 'customer_tags.manage');
$router->get('/system/customers', [CustomerController::class, 'index'], 'customers.view', true);
// Customer originals keep the current tender workspace and explicit document scope.
$router->post('/system/customers/tender-originals/upload', [\App\Http\Controller\CustomerTenderOriginalController::class, 'upload'], ['customers.view','customers.edit'], true);
$router->post('/system/customers/tender-originals/years', [\App\Http\Controller\CustomerTenderOriginalController::class, 'years'], ['customers.view','customers.edit'], true);
$router->get('/system/customers/tender-originals/download', [\App\Http\Controller\CustomerTenderOriginalController::class, 'download'], 'customers.view', true);
$router->get('/system/customers/export', [CustomerController::class, 'export'], 'customers.view', true);
$router->get('/system/customers/creation-log', [\App\Http\Controller\CustomerCreationLogController::class, 'index'], Router::SUPERADMIN);
$router->get('/system/customers/show', [CustomerController::class, 'show'], 'customers.view', true);
$router->get('/system/customers/transport-prices', [\App\Http\Controller\CustomerTransportPriceController::class, 'index'], 'customers.view');
$router->post('/system/customers/transport-price', [\App\Http\Controller\CustomerTransportPriceController::class, 'save'], 'customers.edit');
// Decision A1 (26.11.2026): tenant-filtered customer offer analysis.
$router->get('/system/customers/offer-analysis', [CustomerController::class, 'offerAnalysis'], 'offers.analytics', tenantReady: true);
$router->get('/system/customers/create', [CustomerController::class, 'create'], 'customers.edit', true);
$router->post('/system/customers/create', [CustomerController::class, 'create'], 'customers.edit', true);
$router->get('/system/customers/edit', [CustomerController::class, 'edit'], 'customers.edit', true);
$router->post('/system/customers/edit', [CustomerController::class, 'edit'], 'customers.edit', true);
$router->post('/system/customers/check-vat', [CustomerController::class, 'checkVat'], 'customers.edit', true);
$router->post('/system/customers/address-duplicates', [CustomerController::class, 'addressDuplicates'], 'customers.edit', true);
// Decision Z1 (26.11.2026): tenant path saves the tenant's own responsibility values.
$router->post('/system/customers/default-offer-contacts', [CustomerController::class, 'saveDefaultOfferContacts'], 'customers.edit', tenantReady: true);
$router->post('/system/customers/document-order-access', [\App\Http\Controller\TransportOrderAccessController::class, 'change'], 'customers.edit');
$router->post('/system/customers/request-access/generate', [CustomerController::class, 'generateRequestAccess'], 'customers.edit');
$router->post('/system/customers/request-access/update', [CustomerController::class, 'updateRequestAccess'], 'customers.edit');
$router->post('/system/customers/price-lists/generate', [CustomerController::class, 'generatePriceList'], 'customers.edit');
$router->post('/system/customers/price-lists/activate', [CustomerController::class, 'activatePriceList'], 'customers.edit');
$router->post('/system/customers/price-lists/configure-access', [CustomerController::class, 'configureFormPriceList'], 'customers.edit');
$router->get('/system/customers/open-by-phone', [CustomerController::class, 'openByPhone'], 'customers.view', true);
$router->get('/system/customers/search', [CustomerController::class, 'search'], 'customers.view', true);
$router->get('/system/customers/logo', [CustomerController::class, 'logo'], 'customers.view', true);
$router->get('/system/load-securing/image', [CustomerController::class, 'loadSecuringImage'], Router::LOGIN, true);
$router->get('/system/customer-contacts', [CustomerContactController::class, 'index'], 'customers.view', true);
$router->post('/system/customer-contacts', [CustomerContactController::class, 'index'], 'customers.edit', true);
$router->get('/system/address-book-sync', [CustomerContactController::class, 'addressBook'], 'customers.view');
$router->get('/system/customer-contacts/search', [CustomerContactController::class, 'search'], 'customers.view', true);
$router->get('/system/customer-contact/create', [CustomerContactController::class, 'createPage'], 'customers.edit', true);
$router->get('/system/customer-contact/branches', [CustomerContactController::class, 'branches'], 'customers.edit', true);
$router->post('/system/customer-contact/create', [CustomerContactController::class, 'createPage'], 'customers.edit', true);
$router->post('/system/customer-contact/signature-extract', [\App\Http\Controller\ContactSignatureController::class, 'customer'], 'customers.edit', true);
$router->get('/system/customer-contact/edit', [CustomerContactController::class, 'edit'], 'customers.edit', true);
$router->post('/system/customer-contact/edit', [CustomerContactController::class, 'edit'], 'customers.edit', true);
$router->post('/system/customer-contact/delete', [CustomerContactController::class, 'delete'], 'customers.edit', true);
$router->post('/system/customer-contact/tl-difference', [CustomerContactController::class, 'tlDifference'], 'customers.edit', true);
$router->post('/system/customer-contact/address-book-sync', [CustomerContactController::class, 'syncAddressBook'], 'customers.view');
$router->post('/system/customer-contacts/address-book-sync-all', [CustomerContactController::class, 'syncAllAddressBook'], 'customers.view');
$router->post('/system/customer-contacts/address-book-process-queue', [CustomerContactController::class, 'processAddressBookQueue'], 'customers.view');
$router->get('/cron/customer-contact-address-book-sync', [CustomerContactController::class, 'addressBookQueueCron'], Router::PUBLIC);
$router->get('/cron/customer-contact-address-book-sync/index.php', [CustomerContactController::class, 'addressBookQueueCron'], Router::PUBLIC);
$router->get('/public/cron/customer-contact-address-book-sync/index.php', [CustomerContactController::class, 'addressBookQueueCron'], Router::PUBLIC);
$router->get('/system/customer-contact/introduction', [CustomerContactController::class, 'introduction'], 'customers.view');
$router->post('/system/customer-contact/introduction', [CustomerContactController::class, 'introduction'], 'customers.edit');
$router->get('/system/customer-addresses', [CustomerAddressController::class, 'index'], 'customers.view', true);
$router->get('/system/customer-addresses/search', [CustomerAddressController::class, 'search'], 'customers.view', true);
$router->get('/system/customer-address/edit', [CustomerAddressController::class, 'edit'], 'customers.edit', true);
$router->post('/system/customer-address/edit', [CustomerAddressController::class, 'edit'], 'customers.edit', true);
// Adresspool Paket 3 (23.11.2026): Systemadresse einer vorhandenen Adresse des Unternehmens zuordnen.
$router->get('/system/customer-source/assign', [\App\Http\Controller\CustomerSourceController::class, 'assign'], 'customers.edit', true);
$router->post('/system/customer-source/assign', [\App\Http\Controller\CustomerSourceController::class, 'assign'], 'customers.edit', true);
// Adresspool Paket 4a (23.11.2026): „Prüfung abgeschlossen“ für aus dem Pool angelegte Unternehmen.
$router->post('/system/customer-source/review-done', [\App\Http\Controller\CustomerSourceController::class, 'reviewDone'], 'customers.edit', true);
// Adresspool Paket 4b (23.11.2026): Hauptadresse aus VIES übernehmen (Hinweis im Reiter Adressen).
$router->post('/system/customer-source/vies-adopt', [\App\Http\Controller\CustomerSourceController::class, 'viesAdopt'], 'customers.edit', true);
$router->post('/system/customer-address/delete', [CustomerAddressController::class, 'delete'], 'customers.edit', true);
// Nutzerentscheidung N3 (26.11.2026): Newsletter-Routen mandantenfähig (NewsletterTenantScope), Bereich Leads.
$router->get('/system/newsletters', [NewsletterController::class, 'index'], 'newsletters.manage', true);
$router->get('/system/settings/newsletter-types', [TenantNewsletterPolicyController::class, 'index'], Router::LOGIN, true);
$router->post('/system/settings/newsletter-types', [TenantNewsletterPolicyController::class, 'index'], Router::LOGIN, true);
$router->get('/system/newsletters/templates', [NewsletterController::class, 'templates'], 'newsletters.manage', true);
$router->get('/system/newsletters/templates/create', [NewsletterController::class, 'createCampaignTemplate'], 'newsletters.manage', true);
$router->post('/system/newsletters/templates/create', [NewsletterController::class, 'createCampaignTemplate'], 'newsletters.manage', true);
$router->get('/system/newsletters/attachments', [NewsletterController::class, 'attachments'], 'newsletters.manage', true);
$router->post('/system/newsletters/attachments/upload', [NewsletterController::class, 'uploadAttachment'], 'newsletters.manage', true);
$router->post('/system/newsletters/attachments/archive', [NewsletterController::class, 'archiveAttachment'], 'newsletters.manage', true);
$router->post('/system/settings/newsletters/attachment-categories/save', [NewsletterController::class, 'saveAttachmentCategory'], 'newsletters.manage', true);
$router->post('/system/settings/newsletters/attachment-categories/archive', [NewsletterController::class, 'archiveAttachmentCategory'], 'newsletters.manage', true);
$router->post('/system/settings/newsletters/attachment-categories/restore', [NewsletterController::class, 'restoreAttachmentCategory'], 'newsletters.manage', true);
$router->get('/system/newsletters/templates/edit', [NewsletterController::class, 'editCampaignTemplate'], 'newsletters.manage', true);
$router->post('/system/newsletters/templates/edit', [NewsletterController::class, 'editCampaignTemplate'], 'newsletters.manage', true);
$router->post('/system/newsletters/templates/from-campaign', [NewsletterController::class, 'saveCampaignTemplate'], 'newsletters.manage', true);
$router->post('/system/newsletters/templates/delete', [NewsletterController::class, 'deleteCampaignTemplate'], 'newsletters.manage', true);
$router->get('/system/newsletters/lists/create', [NewsletterController::class, 'createList'], 'newsletters.manage', true);
$router->post('/system/newsletters/lists/create', [NewsletterController::class, 'createList'], 'newsletters.manage', true);
$router->get('/system/newsletters/lists/show', [NewsletterController::class, 'showList'], 'newsletters.manage', true);
$router->get('/system/newsletters/lists/edit', [NewsletterController::class, 'editList'], 'newsletters.manage', true);
$router->post('/system/newsletters/lists/edit', [NewsletterController::class, 'editList'], 'newsletters.manage', true);
$router->post('/system/newsletters/lists/delete', [NewsletterController::class, 'deleteList'], 'newsletters.manage', true);
// Nutzerauftrag 18.11.2026: Kampagnen-Editor auch im Budget-Modus (budget.manage, nur Info-Mail an „Budget-Bearbeiter“).
// Zugriff: newsletters.manage oder Budget-Modus, live geprüft in NewsletterController::authorize().
$router->get('/system/newsletters/campaigns/edit', [NewsletterController::class, 'editCampaign'], Router::LOGIN, true);
$router->post('/system/newsletters/campaigns/edit', [NewsletterController::class, 'editCampaign'], Router::LOGIN, true);
$router->get('/system/newsletters/system-recipient-preset', [NewsletterController::class, 'systemRecipientPreset'], 'newsletters.manage', true);
$router->post('/system/newsletters/campaigns/apply-template', [NewsletterController::class, 'applyCampaignTemplate'], 'newsletters.manage', true);
$router->post('/system/newsletters/company-presentation/customer', [NewsletterController::class, 'prepareCustomerPresentation'], 'newsletters.manage', true);
$router->get('/system/newsletters/campaigns/preview', [NewsletterController::class, 'previewCampaign'], Router::LOGIN, true);
$router->get('/system/newsletters/campaigns/progress', [NewsletterController::class, 'campaignProgress'], Router::LOGIN, true);
$router->post('/system/newsletters/campaigns/feedback', [NewsletterController::class, 'saveCampaignFeedback'], 'newsletters.manage', true);
$router->post('/system/newsletters/campaigns/feedback/customer', [NewsletterController::class, 'prepareCustomerFromFeedback'], 'newsletters.manage', true);
$router->post('/system/newsletters/campaigns/test', [NewsletterController::class, 'testCampaign'], Router::LOGIN, true);
$router->post('/system/newsletters/campaigns/delete', [NewsletterController::class, 'deleteCampaign'], Router::LOGIN, true);
$router->post('/system/newsletters/campaigns/duplicate-cancelled', [NewsletterController::class, 'duplicateCancelledCampaign'], 'newsletters.manage', true);
$router->post('/system/newsletters/campaigns/resend-system-contact', [NewsletterController::class, 'resendCampaignToSystemContact'], 'newsletters.manage', true);
$router->post('/system/newsletters/campaigns/queue', [NewsletterController::class, 'queueCampaign'], Router::LOGIN, true);
$router->post('/system/newsletters/campaigns/cancel', [NewsletterController::class, 'cancelCampaignQueue'], Router::LOGIN, true);
$router->post('/system/newsletters/process', [NewsletterController::class, 'processQueue'], 'newsletters.manage', true);
$router->post('/system/newsletters/images/upload', [NewsletterController::class, 'uploadImage'], Router::LOGIN, true);
$router->post('/system/newsletters/images/import-attachment', [NewsletterController::class, 'importAttachmentImage'], 'newsletters.manage', true);
$router->post('/system/newsletters/images/archive', [NewsletterController::class, 'archiveImage'], 'newsletters.manage', true);
$router->get('/system/settings/newsletters', [NewsletterController::class, 'settings'], 'newsletters.manage', true);
$router->post('/system/settings/newsletters', [NewsletterController::class, 'settings'], 'newsletters.manage', true);
$router->get('/system/settings/dashboard-greetings', [DashboardGreetingController::class, 'index'], 'settings.dashboard');
$router->get('/system/settings/ai', [\App\Http\Controller\AiSettingsController::class, 'index'], Router::SUPERADMIN);
$router->post('/system/settings/ai', [\App\Http\Controller\AiSettingsController::class, 'index'], Router::SUPERADMIN);
$router->post('/system/settings/dashboard-greetings', [DashboardGreetingController::class, 'index'], 'settings.dashboard');
// Nutzerauftrag 26.11.2026: einheitliche Livesuche-Verzögerung; Zugriff nur aktive Sysadmins (Prüfung im Controller über SysadminAccess).
$router->get('/system/settings/live-search', [\App\Http\Controller\LiveSearchSettingsController::class, 'index'], Router::LOGIN);
$router->post('/system/settings/live-search', [\App\Http\Controller\LiveSearchSettingsController::class, 'index'], Router::LOGIN);
$router->get('/system/settings/tenant-company-contact', [TenantCompanyContactController::class, 'index'], 'offers.templates');
$router->post('/system/settings/tenant-company-contact', [TenantCompanyContactController::class, 'index'], 'offers.templates');
$router->get('/system/settings/company-contact', [CompanyContactSettingsController::class, 'index'], 'offers.templates');
$router->get('/system/settings/monthly-vat-check/run', [MonthlyVatCheckActionController::class, 'run'], Router::SUPERADMIN);
$router->post('/system/settings/monthly-vat-check/run', [MonthlyVatCheckActionController::class, 'run'], Router::SUPERADMIN);
$router->get('/system/settings/monthly-vat-check/process', [MonthlyVatCheckActionController::class, 'process'], Router::SUPERADMIN);
$router->post('/system/settings/monthly-vat-check/process', [MonthlyVatCheckActionController::class, 'process'], Router::SUPERADMIN);
$router->post('/system/settings/monthly-vat-check/cancel', [MonthlyVatCheckActionController::class, 'cancel'], Router::SUPERADMIN);
$router->get('/system/settings/monthly-vat-check/resend', [MonthlyVatCheckActionController::class, 'resend'], Router::SUPERADMIN);
$router->post('/system/settings/monthly-vat-check/resend', [MonthlyVatCheckActionController::class, 'resend'], Router::SUPERADMIN);
$router->get('/system/vat-checks/resend', [MonthlyVatCheckActionController::class, 'resend'], Router::SUPERADMIN);
$router->post('/system/vat-checks/resend', [MonthlyVatCheckActionController::class, 'resend'], Router::SUPERADMIN);
$router->get('/system/vat-checks/address-correct', [MonthlyVatCheckActionController::class, 'correctAddress'], Router::SUPERADMIN);
$router->post('/system/vat-checks/address-correct', [MonthlyVatCheckActionController::class, 'correctAddress'], Router::SUPERADMIN);
$router->get('/system/settings/monthly-vat-check/report.csv', [MonthlyVatCheckActionController::class, 'csv'], Router::SUPERADMIN);
$router->get('/system/vat-checks/report.csv', [MonthlyVatCheckActionController::class, 'csv'], Router::SUPERADMIN);
$router->get('/system/settings/monthly-vat-check/hmrc-test', [MonthlyVatCheckActionController::class, 'testHmrc'], Router::SUPERADMIN);
$router->post('/system/settings/monthly-vat-check/hmrc-test', [MonthlyVatCheckActionController::class, 'testHmrc'], Router::SUPERADMIN);
$router->post('/system/settings/company-contact', [CompanyContactSettingsController::class, 'index'], 'offers.templates');
$router->get('/system/settings/order-mail', [ContactSettingsController::class, 'orderMail'], 'offers.blocks');
$router->post('/system/settings/order-mail', [ContactSettingsController::class, 'orderMail'], 'offers.blocks');
$router->get('/system/settings/departments', [ContactSettingsController::class, 'departments'], 'offers.blocks');
$router->post('/system/settings/departments', [ContactSettingsController::class, 'departments'], 'offers.blocks');
$router->get('/system/settings/responsibilities', [ContactSettingsController::class, 'responsibilities'], 'offers.blocks');
$router->post('/system/settings/responsibilities', [ContactSettingsController::class, 'responsibilities'], 'offers.blocks');
$router->get('/system/settings/contact-roles', [ContactSettingsController::class, 'roles'], 'offers.blocks');
$router->post('/system/settings/contact-roles', [ContactSettingsController::class, 'roles'], 'offers.blocks');
$router->get('/system/settings/contacts', [ContactSettingsController::class, 'index'], 'offers.blocks');
$router->post('/system/settings/contacts', [ContactSettingsController::class, 'index'], 'offers.blocks');
$router->get('/system/offers/contacts', [ContactSettingsController::class, 'offerContacts'], 'offers.blocks', tenantReady: true);
$router->post('/system/offers/contacts', [ContactSettingsController::class, 'offerContacts'], 'offers.blocks', tenantReady: true);
$router->get('/system/offers/freight', [OfferSettingsController::class, 'freight'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/freight', [OfferSettingsController::class, 'freight'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/freight-template', [OfferSettingsController::class, 'freightTemplate'], 'offers.edit', tenantReady: true);
$router->get('/system/settings/offer-numbering', [\App\Http\Controller\OfferNumberingController::class, 'index'], 'offers.templates');
$router->post('/system/settings/offer-numbering', [\App\Http\Controller\OfferNumberingController::class, 'index'], 'offers.templates');
$router->get('/system/offers/settings', [\App\Http\Controller\OfferNumberingController::class, 'index'], 'offers.templates', tenantReady: true);
$router->post('/system/offers/settings', [\App\Http\Controller\OfferNumberingController::class, 'index'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/block-groups', [OfferSettingsController::class, 'blockGroups'], 'offers.blocks', tenantReady: true);
$router->post('/system/settings/block-groups', [OfferSettingsController::class, 'blockGroups'], 'offers.blocks', tenantReady: true);
$router->get('/system/offers/block-groups', [OfferSettingsController::class, 'blockGroups'], 'offers.blocks', tenantReady: true);
$router->post('/system/offers/block-groups', [OfferSettingsController::class, 'blockGroups'], 'offers.blocks', tenantReady: true);
$router->get('/system/settings/services', [OfferSettingsController::class, 'services'], 'offers.services', tenantReady: true);
$router->post('/system/settings/services', [OfferSettingsController::class, 'services'], 'offers.services', tenantReady: true);
$router->get('/system/offers/services', [OfferSettingsController::class, 'legacyServices'], 'offers.services', tenantReady: true);
$router->post('/system/offers/services', [OfferSettingsController::class, 'legacyServices'], 'offers.services', tenantReady: true);
$router->get('/system/settings/sea-freight', [\App\Http\Controller\SeaFreightSettingsController::class, 'index'], 'offers.blocks');
$router->post('/system/settings/sea-freight', [\App\Http\Controller\SeaFreightSettingsController::class, 'index'], 'offers.blocks');
// Nutzerentscheidung 26.11.2026: globaler Katalog „Projekt- u. Sondertransporte“, gleiche Zugriffsregel wie die Bausteinpflege.
$router->get('/system/settings/special-transport', [\App\Http\Controller\SpecialTransportSettingsController::class, 'index'], 'offers.blocks', tenantReady: true);
$router->post('/system/settings/special-transport', [\App\Http\Controller\SpecialTransportSettingsController::class, 'index'], 'offers.blocks', tenantReady: true);
$router->get('/system/settings/blocks', [OfferSettingsController::class, 'blocks'], 'offers.blocks', tenantReady: true);
$router->post('/system/settings/blocks', [OfferSettingsController::class, 'blocks'], 'offers.blocks', tenantReady: true);
$router->post('/system/settings/blocks/pdf-layout', [\App\Http\Controller\OfferPdfTemplateSettingsController::class, 'save'], 'offers.blocks', tenantReady: true);
$router->get('/system/offers/blocks', [OfferSettingsController::class, 'blocks'], 'offers.blocks', tenantReady: true);
$router->post('/system/offers/blocks', [OfferSettingsController::class, 'blocks'], 'offers.blocks', tenantReady: true);
$router->get('/system/offers/svs-insurance', [OfferSettingsController::class, 'svsInsurance'], 'offers.blocks', tenantReady: true);
$router->post('/system/offers/svs-insurance', [OfferSettingsController::class, 'svsInsurance'], 'offers.blocks', tenantReady: true);
$router->get('/system/settings/fuel-surcharges', [OfferSettingsController::class, 'surcharges'], 'offers.blocks', tenantReady: true);
$router->post('/system/settings/fuel-surcharges', [OfferSettingsController::class, 'surcharges'], 'offers.blocks', tenantReady: true);
$router->get('/system/offers/surcharges', [OfferSettingsController::class, 'surcharges'], 'offers.blocks', tenantReady: true);
$router->post('/system/offers/surcharges', [OfferSettingsController::class, 'surcharges'], 'offers.blocks', tenantReady: true);
$router->get('/system/settings/tariff-countries', [OfferSettingsController::class, 'tariffCountries'], 'offers.tariffs', tenantReady: true);
$router->post('/system/settings/tariff-countries', [OfferSettingsController::class, 'tariffCountries'], 'offers.tariffs', tenantReady: true);
$router->get('/system/offers/tariff-countries', [OfferSettingsController::class, 'tariffCountries'], 'offers.tariffs', tenantReady: true);
$router->post('/system/offers/tariff-countries', [OfferSettingsController::class, 'tariffCountries'], 'offers.tariffs', tenantReady: true);
$router->get('/system/settings/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/system/settings/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/system/offers/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs', tenantReady: true);
$router->post('/system/offers/tariff-matrix', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs', tenantReady: true);
$router->get('/system/settings/matrix-admin', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/system/settings/matrix-admin', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/system/offers/matrix-admin', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs', tenantReady: true);
$router->post('/system/offers/matrix-admin', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs', tenantReady: true);
$router->get('/system/settings/freight-import', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/system/settings/freight-import', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/system/settings/design-media', [\App\Http\Controller\TenantDesignParameterController::class, 'media'], Router::LOGIN);
$router->get('/system/settings/design-patterns', [DesignPatternController::class, 'show'], Router::LOGIN);
$router->get('/system/settings/design', [DesignSettingsController::class, 'index'], 'settings.design');
$router->post('/system/settings/design', [DesignSettingsController::class, 'index'], 'settings.design');
$router->get('/system/settings/project-colors', [DesignSettingsController::class, 'projectColors'], 'offers.templates');
$router->post('/system/settings/project-colors', [DesignSettingsController::class, 'projectColors'], 'offers.templates');
$router->get('/system/settings/customer-portal', [CommunicationSettingsController::class, 'customerPortal'], 'offers.templates');
$router->post('/system/settings/customer-portal', [CommunicationSettingsController::class, 'customerPortal'], 'offers.templates');
$router->get('/system/settings/contact-data-completion', [CommunicationSettingsController::class, 'contactDataCompletion'], Router::SUPERADMIN);
$router->post('/system/settings/contact-data-completion', [CommunicationSettingsController::class, 'contactDataCompletion'], Router::SUPERADMIN);
$router->post('/system/settings/contact-data-completion/run', [CommunicationSettingsController::class, 'runContactDataCompletion'], Router::SUPERADMIN);
$router->post('/system/settings/contact-data-completion/test', [CommunicationSettingsController::class, 'testContactDataCompletion'], Router::SUPERADMIN);
$router->post('/system/settings/contact-data-completion/report-to-me', [CommunicationSettingsController::class, 'reportContactDataCompletion'], Router::SUPERADMIN);
$router->get('/system/settings/design-system', [DesignSystemController::class, 'show'], 'settings.design');
$router->post('/system/settings/design-system/spacing', [DesignSystemController::class, 'saveSpacing'], 'settings.design');
$router->get('/system/settings/block-service-group', [\App\Http\Controller\OfferServiceCatalogController::class, 'index'], 'offers.edit', tenantReady: true);
$router->post('/system/settings/block-service-group', [\App\Http\Controller\OfferServiceCatalogController::class, 'index'], 'offers.edit', tenantReady: true);
$router->get('/system/settings/block-templates', [OfferBlockTemplateController::class, 'index'], 'offers.edit', tenantReady: true);
$router->post('/system/settings/block-templates', [OfferBlockTemplateController::class, 'index'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/block-templates', [OfferBlockTemplateController::class, 'index'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/block-templates', [OfferBlockTemplateController::class, 'index'], 'offers.edit', tenantReady: true);
$router->get('/system/settings/lead-statuses', [LeadStatusController::class, 'index'], 'offers.templates', tenantReady: true);
$router->post('/system/settings/lead-statuses', [LeadStatusController::class, 'index'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/signatures', [SignatureSettingsController::class, 'index'], 'settings.signatures');
$router->post('/system/settings/signatures', [SignatureSettingsController::class, 'index'], 'settings.signatures');
$router->get('/system/settings/mail', [MailSettingsController::class, 'index'], 'settings.mail');
$router->post('/system/settings/mail', [MailSettingsController::class, 'index'], 'settings.mail');
$router->post('/system/settings/mail/signature-preview', [\App\Http\Controller\MailSignaturePreviewController::class, 'preview'], 'settings.mail');
$router->get('/system/settings/mail-senders', [\App\Http\Controller\TenantM365SenderController::class, 'index'], Router::LOGIN);
$router->post('/system/settings/mail-senders', [\App\Http\Controller\TenantM365SenderController::class, 'index'], Router::LOGIN);
$router->get('/system/settings/mail/run-sales-reminders', [MailSettingsController::class, 'runSalesReminders'], ['settings.mail','offers.mail']);
$router->get('/system/settings/mail/oauth/start', [MailSettingsController::class, 'oauthStart'], 'settings.mail');
$router->get('/system/settings/mail/oauth/callback', [MailSettingsController::class, 'oauthCallback'], 'settings.mail');
$router->get('/system/settings/mail/oauth/disconnect', [MailSettingsController::class, 'oauthDisconnect'], 'settings.mail');
$router->get('/system/settings/mail-footers', [\App\Http\Controller\MailFooterSettingsController::class, 'index'], 'settings.mail', tenantReady: true);
$router->post('/system/settings/mail-footers', [\App\Http\Controller\MailFooterSettingsController::class, 'index'], 'settings.mail', tenantReady: true);
$router->get('/system/settings/mail-templates', [MailTemplateSettingsController::class, 'index'], 'settings.mail');
$router->post('/system/settings/mail-templates', [MailTemplateSettingsController::class, 'index'], 'settings.mail');
$router->get('/system/users', [SystemAdministrationController::class, 'users'], 'users.manage');
$router->get('/system/roles', [SystemAdministrationController::class, 'roles'], 'users.manage');
$router->post('/system/roles', [SystemAdministrationController::class, 'roles'], 'users.manage');
$router->get('/system/system/oauth-login', [SystemAdministrationController::class, 'oauthLogin'], 'system.view');
$router->post('/system/system/oauth-login', [SystemAdministrationController::class, 'oauthLogin'], 'system.view');
$router->get('/system/system/view-as-role', [SystemAdministrationController::class, 'viewAsRole'], Router::SUPERADMIN);
$router->post('/system/system/view-as-role', [SystemAdministrationController::class, 'viewAsRole'], Router::SUPERADMIN);
$router->get('/system/system/test-500', [SystemAdministrationController::class, 'test500'], 'system.view');
$router->post('/system/system/test-500', [SystemAdministrationController::class, 'test500'], 'system.view');
$router->get('/system/settings/address-data-quality', [SystemAdministrationController::class, 'addressDataQuality'], Router::SUPERADMIN);
$router->get('/system/settings/monthly-vat-check', [SystemAdministrationController::class, 'monthlyVatCheck'], Router::SUPERADMIN);
$router->get('/system/dashboard/monthly-vat-progress', [SystemCronController::class, 'monthlyVatProgress'], Router::SUPERADMIN);
$router->post('/system/settings/monthly-vat-check', [SystemAdministrationController::class, 'monthlyVatCheck'], Router::SUPERADMIN);
$router->get('/system/vat-checks', [SystemAdministrationController::class, 'vatChecks'], Router::SUPERADMIN);
$router->get('/system/system/mssql-drivers', [SystemAdministrationController::class, 'mssqlDrivers'], 'settings.view');
$router->get('/system/networks', [SystemAdministrationController::class, 'trustedNetworks'], 'networks.manage');
$router->post('/system/networks', [SystemAdministrationController::class, 'trustedNetworks'], 'networks.manage');
$router->get('/system/settings/trusted-networks', [SystemAdministrationController::class, 'trustedNetworks'], 'networks.manage');
$router->post('/system/settings/trusted-networks', [SystemAdministrationController::class, 'trustedNetworks'], 'networks.manage');
$router->get('/system/settings/help', [SystemAdministrationController::class, 'help'], 'system.view');
$router->post('/system/settings/help', [SystemAdministrationController::class, 'help'], 'system.view');
$router->get('/system/settings/logging', [SystemAdministrationController::class, 'logging'], 'logging.view');
$router->get('/system/settings/ai-request-log', [\App\Http\Controller\AiRequestLogController::class, 'index'], Router::SUPERADMIN);
$router->get('/system/settings/mail-log', [\App\Http\Controller\MailLogController::class, 'index'], Router::SUPERADMIN);
$router->get('/system/settings/mail-log/show', [\App\Http\Controller\MailLogController::class, 'show'], Router::SUPERADMIN);
$router->get('/system/settings/mail-log/attachment', [\App\Http\Controller\MailLogController::class, 'attachment'], Router::SUPERADMIN);
$router->post('/system/settings/logging', [SystemAdministrationController::class, 'logging'], 'logging.view');
$router->get('/system/settings/improvement-suggestions', [SystemAdministrationController::class, 'improvementSuggestions'], 'settings.view');
$router->get('/system/system', [SystemAdministrationController::class, 'status'], 'system.view');
$router->post('/system/system', [SystemAdministrationController::class, 'status'], 'system.view');
$router->get('/system/system/compatibility', [SystemAdministrationController::class, 'compatibility'], Router::SUPERADMIN);
$router->get('/system/system/cron-jobs', [SystemAdministrationController::class, 'cronJobs'], Router::SUPERADMIN);
$router->post('/system/system/cron-jobs', [SystemAdministrationController::class, 'cronJobs'], Router::SUPERADMIN);
$router->get('/system/settings', [SystemAdministrationController::class, 'settings'], 'settings.view');
$router->get('/system/settings/block-categories', [SystemAdministrationController::class, 'blockCategories'], 'offers.blocks');
$router->get('/system/settings/customer-types', [\App\Http\Controller\CustomerTypeSettingsController::class, 'index'], 'settings.view', tenantReady: true);
$router->post('/system/settings/customer-types', [\App\Http\Controller\CustomerTypeSettingsController::class, 'index'], ['settings.view','settings.edit'], tenantReady: true);
$router->get('/system/settings/customer-defaults', [\App\Http\Controller\CustomerDefaultsController::class, 'index'], 'settings.view');
$router->post('/system/settings/customer-defaults', [\App\Http\Controller\CustomerDefaultsController::class, 'index'], 'settings.edit');
$router->get('/system/settings/european-holidays', [SystemAdministrationController::class, 'europeanHolidays'], Router::LOGIN);
$router->get('/system/tools/european-holidays', [SystemAdministrationController::class, 'europeanHolidays'], Router::LOGIN);
$router->get('/system/settings/upload-info', [SystemAdministrationController::class, 'uploadInfo'], 'settings.design');
$router->get('/system/settings/m365-login', [SystemAdministrationController::class, 'oauthLoginAlias'], 'system.view');
$router->get('/system/settings/microsoft-login', [SystemAdministrationController::class, 'oauthLoginAlias'], 'system.view');
$router->get('/system/settings/oauth-login', [SystemAdministrationController::class, 'oauthLoginAlias'], 'system.view');
$router->get('/system/settings/mail-css-check', [SystemAdministrationController::class, 'mailCssCheck'], 'settings.mail');
$router->get('/system/settings/mail-html-check', [SystemAdministrationController::class, 'mailHtmlCheck'], 'settings.mail');
$router->get('/system/settings/improvement-suggestions/show', [SystemAdministrationController::class, 'improvementSuggestionShow'], 'settings.view');
$router->post('/system/settings/improvement-suggestions/show', [SystemAdministrationController::class, 'improvementSuggestionShow'], 'settings.view');
$router->get('/system/settings/tariffs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/system/settings/tariffs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/system/signature', [UserSignatureController::class, 'index'], Router::LOGIN);
$router->post('/system/signature', [UserSignatureController::class, 'index'], Router::LOGIN);
$router->get('/system/tools/freight-converter/templates/document', [\App\Http\Controller\FreightConverterDocumentTemplateController::class, 'index'], Router::LOGIN);
$router->post('/system/tools/freight-converter/templates/document', [\App\Http\Controller\FreightConverterDocumentTemplateController::class, 'save'], Router::LOGIN);
$router->post('/system/tools/freight-converter/templates/document/upload', [\App\Http\Controller\FreightConverterDocumentTemplateController::class, 'upload'], Router::LOGIN);
$router->get('/system/tools/freight-converter/templates/customers', [\App\Http\Controller\FreightConverterTemplateController::class, 'customers'], Router::LOGIN);
$router->get('/system/tools/freight-converter/templates', [\App\Http\Controller\FreightConverterTemplateController::class, 'index'], Router::LOGIN);
$router->post('/system/tools/freight-converter/templates', [\App\Http\Controller\FreightConverterTemplateController::class, 'index'], Router::LOGIN);
$router->get('/system/tools/freight-converter', [\App\Http\Controller\FreightConverterController::class, 'index'], Router::LOGIN);
$router->get('/system/tools/freight-converter/script', [\App\Http\Controller\FreightConverterController::class, 'script'], Router::LOGIN);
$router->get('/system/tools/freight-converter/state', [\App\Http\Controller\FreightConverterController::class, 'state'], Router::LOGIN);
$router->post('/system/tools/freight-converter/state', [\App\Http\Controller\FreightConverterController::class, 'save'], Router::LOGIN);
$router->get('/system/tools/freight-converter/events', [\App\Http\Controller\FreightConverterController::class, 'events'], Router::LOGIN);
$router->get('/system/tools/freight-converter/files', [\App\Http\Controller\FreightConverterController::class, 'files'], Router::LOGIN);
$router->post('/system/tools/freight-converter/files', [\App\Http\Controller\FreightConverterController::class, 'upload'], Router::LOGIN);
$router->get('/system/tools/freight-converter/download', [\App\Http\Controller\FreightConverterController::class, 'download'], Router::LOGIN);
$router->get('/system/tools/excel-compare', [ExcelComparisonController::class, 'index'], Router::LOGIN);
$router->post('/system/tools/excel-compare', [ExcelComparisonController::class, 'compare'], Router::LOGIN);
$router->get('/system/tools/fuel-table', [ReferenceDataToolsController::class, 'fuelTable'], Router::LOGIN);
$router->get('/system/tools/trailer-loading', [TrailerLoadingController::class, 'index'], Router::LOGIN);
$router->post('/system/tools/trailer-loading', [TrailerLoadingController::class, 'index'], Router::LOGIN);
$router->get('/system/tools/transport-vehicles', [TransportVehicleController::class, 'index'], 'transport.manage');
$router->post('/system/tools/transport-vehicles', [TransportVehicleController::class, 'index'], 'transport.manage');
$router->get('/system/tools/exchange-rates', [ReferenceDataToolsController::class, 'exchangeRates'], Router::LOGIN);
// Nutzerentscheidung D2 (26.11.2026): Adresskarten-Werkzeug im Mandantenweg (Bereich Kunden); Lead-Zuordnung bleibt Bestandsweg.
$router->get('/system/tools/address-map/saved', [\App\Http\Controller\AddressMapController::class, 'saved'], 'customers.view', tenantReady: true);
$router->post('/system/tools/address-map/delete', [\App\Http\Controller\AddressMapController::class, 'delete'], 'customers.edit', tenantReady: true);
$router->post('/system/tools/address-map/save', [\App\Http\Controller\AddressMapController::class, 'save'], 'customers.edit', tenantReady: true);
$router->post('/system/tools/address-map/pdf', [\App\Http\Controller\AddressMapController::class, 'pdf'], 'customers.view', tenantReady: true);
// Lead-Zuordnung aus dem Kartenwerkzeug (26.11.2026): Auswahl mandantenfähig (LeadAddressMapService::selection, Lead-Rechte).
$router->get('/system/tools/address-map/lead', [\App\Http\Controller\LeadAddressMapController::class, 'index'], 'customers.edit', tenantReady: true);
// Nutzerauftrag 25.11.2026: Fachbereich „Leads“ – mandantenfähige Lead-Routen sind tenantReady (Einzelprüfung im Arbeitspaket
// leads-globalmind-aktivierungspruefung). Nicht freigegeben: Kalender-Sammelaktionen, microsoft/disconnect, introduction.
$router->post('/system/leads/address-map', [\App\Http\Controller\LeadAddressMapController::class, 'assign'], 'customers.edit', true);
$router->post('/system/offers/address-map', [\App\Http\Controller\TenantOfferAddressMapController::class, 'assign'], 'offers.edit', tenantReady: true);
$router->get('/system/tools/address-map', [\App\Http\Controller\AddressMapController::class, 'index'], 'customers.view', tenantReady: true);
$router->get('/system/tools/address-map/customers', [\App\Http\Controller\AddressMapController::class, 'customers'], 'customers.view', tenantReady: true);
$router->post('/system/tools/address-map/prepare', [\App\Http\Controller\AddressMapController::class, 'prepare'], 'customers.view', tenantReady: true);
$router->post('/system/tools/address-map/locate', [\App\Http\Controller\AddressMapController::class, 'locate'], 'customers.view', tenantReady: true);
$router->get('/system/tools/route-distance', [RouteDistanceController::class, 'show'], 'customers.view');
$router->get('/system/tools/route-distance/address-search', [RouteDistanceController::class, 'addressSearch'], 'customers.view');
$router->post('/system/tools/route-distance/calculate', [RouteDistanceController::class, 'calculate'], 'customers.view');
$router->post('/system/tools/route-distance/save', [RouteDistanceController::class, 'save'], 'customers.edit');
$router->post('/system/tools/route-distance/delete', [RouteDistanceController::class, 'delete'], 'customers.edit');
$router->get('/system/leads/introduction', [LeadIntroductionController::class, 'show'], ['customers.view', 'customers.edit', 'newsletters.manage'], true);
$router->post('/system/leads/introduction', [NewsletterController::class, 'prepareLeadIntroduction'], ['customers.view', 'customers.edit', 'newsletters.manage'], true);
$router->get('/system/leads', [\App\Http\Controller\TenantLeadController::class, 'index'], 'customers.view', true);
$router->get('/system/leads/statistics', [\App\Http\Controller\LeadStatisticsController::class, 'index'], 'customers.view', true);
$router->get('/system/leads/statistics/companies', [\App\Http\Controller\LeadStatisticsController::class, 'companies'], 'customers.view', true);
if (\App\Tenancy\TenantCustomerDocumentMode::selected()) {
    $router->get('/system/documents', [\App\Http\Controller\TenantCustomerDocumentController::class, 'index'], Router::LOGIN, true);
    $router->get('/system/documents/customer-search', [\App\Http\Controller\TenantCustomerDocumentController::class, 'customerSearch'], Router::LOGIN, true);
    $router->get('/system/documents/contact-search', [\App\Http\Controller\TenantCustomerDocumentController::class, 'contactSearch'], Router::LOGIN, true);
    $router->get('/system/documents/offer-search', [\App\Http\Controller\TenantCustomerDocumentController::class, 'offerSearch'], Router::LOGIN, true);
    $router->get('/system/documents/edit', [\App\Http\Controller\TenantCustomerDocumentController::class, 'edit'], Router::LOGIN, true);
    $router->post('/system/documents/edit', [\App\Http\Controller\TenantCustomerDocumentController::class, 'edit'], Router::LOGIN, true);
    $router->get('/system/documents/show', [\App\Http\Controller\TenantCustomerDocumentController::class, 'show'], Router::LOGIN, true);
    $router->post('/system/documents/upload', [\App\Http\Controller\TenantCustomerDocumentController::class, 'upload'], Router::LOGIN, true);
    $router->get('/system/documents/download', [\App\Http\Controller\TenantCustomerDocumentController::class, 'download'], Router::LOGIN, true);
    $router->get('/system/documents/pdf', [\App\Http\Controller\TenantCustomerDocumentController::class, 'pdf'], Router::LOGIN, true);
    $router->post('/system/documents/action', [\App\Http\Controller\TenantCustomerDocumentController::class, 'action'], Router::LOGIN, true);
    $router->get('/system/documents/send-internal', [\App\Http\Controller\TenantCustomerDocumentInternalMailController::class, 'index'], Router::LOGIN, true);
    $router->post('/system/documents/send-internal', [\App\Http\Controller\TenantCustomerDocumentInternalMailController::class, 'index'], Router::LOGIN, true);
    $router->get('/dokument', [\App\Http\Controller\TenantCustomerDocumentController::class, 'publicPortal'], Router::PUBLIC, true);
    $router->get('/dokument/download', [\App\Http\Controller\TenantCustomerDocumentController::class, 'publicDownload'], Router::PUBLIC, true);
} else {
$router->get('/system/documents', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'index'], 'customers.view');
$router->get('/system/documents/offer-search', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'offerSearch'], 'customers.view');
$router->get('/system/documents/edit', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'edit'], 'customers.edit');
$router->post('/system/documents/edit', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'edit'], 'customers.edit');
$router->get('/system/documents/show', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'show'], 'customers.view');
$router->post('/system/documents/upload', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'upload'], 'customers.edit');
$router->get('/system/documents/download', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'download'], 'customers.view');
$router->get('/system/documents/pdf', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'pdf'], 'customers.view');
$router->post('/system/documents/action', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'action'], 'customers.edit');
$router->get('/dokument', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'publicPortal'], Router::PUBLIC);
$router->get('/dokument/download', [\App\Http\Controller\CustomerDocumentCutoverController::class, 'publicDownload'], Router::PUBLIC);
}
$router->get('/system/settings/documents', [DesignSettingsController::class, 'documentsRedirect'], 'settings.design');
$router->post('/system/settings/documents', [DesignSettingsController::class, 'documentsRedirect'], 'settings.design');
$router->get('/system/tenant-leads/people-search', [\App\Http\Controller\TenantLeadFormController::class, 'people'], 'customers.edit', true);
$router->get('/system/tenant-leads/customer-search', [\App\Http\Controller\TenantLeadFormController::class, 'customers'], 'customers.edit', true);
$router->get('/system/leads/calendar', [LeadController::class, 'calendar'], 'customers.view', true);
$router->get('/system/leads/create', [\App\Http\Controller\TenantLeadFormController::class, 'create'], 'customers.edit', true);
$router->post('/system/leads/create', [\App\Http\Controller\TenantLeadFormController::class, 'create'], 'customers.edit', true);
$router->get('/system/leads/edit', [\App\Http\Controller\TenantLeadFormController::class, 'edit'], 'customers.edit', true);
$router->post('/system/leads/edit', [\App\Http\Controller\TenantLeadFormController::class, 'edit'], 'customers.edit', true);
$router->get('/system/leads/show', [\App\Http\Controller\TenantLeadController::class, 'show'], 'customers.view', true);
$router->post('/system/leads/show', [\App\Http\Controller\TenantLeadController::class, 'show'], 'customers.edit', true);
$router->post('/system/leads/entry-create', [LeadController::class, 'entryCreate'], 'customers.edit', true);
$router->post('/system/leads/delete', [LeadController::class, 'delete'], 'customers.edit', true);
$router->get('/system/leads/customer-search', [LeadLookupController::class, 'customerSearch'], 'customers.view', true);
$router->get('/system/leads/contact-search', [LeadLookupController::class, 'contactSearch'], 'customers.view', true);
$router->get('/system/leads/customer-context', [LeadLookupController::class, 'customerContext'], 'customers.view', true);
$router->get('/system/leads/mail-inbox', [LeadMailInboxController::class, 'index'], 'customers.edit', true);
$router->get('/mail', [LeadMailInboxController::class, 'wemail'], 'customers.edit');
$router->get('/mail/design-media', [\App\Http\Controller\WeMailDesignController::class, 'media'], 'customers.edit');
// User decision 09.11.2026: logos/favicon of the current further tenant in the backend (basic function, TenantAreaBoundary::NEUTRAL).
$router->get('/system/tenant-design-media', [\App\Http\Controller\TenantBackendDesignController::class, 'media'], Router::LOGIN);
// Nutzerentscheidung 26.11.2026: WeMail follow-ups in the tenant areas (offers, tenders); basic WeMail: TenantWeMail::BASIC.
$router->get('/mail/offer', [\App\Http\Controller\MailOfferController::class, 'review'], 'offers.edit', tenantReady: true);
$router->post('/mail/offer', [\App\Http\Controller\MailOfferController::class, 'review'], 'offers.edit', tenantReady: true);
// Paket C-II-d d4 (decision D6, 25.11.2026): tenant offer mode in MailOfferController/MailOfferDraftService.
$router->get('/system/offers/from-mail/create', [\App\Http\Controller\MailOfferController::class, 'create'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/from-mail/create', [\App\Http\Controller\MailOfferController::class, 'create'], 'offers.edit', tenantReady: true);
$router->get('/mail/attachment', [LeadMailInboxController::class, 'attachment'], 'customers.edit');
$router->get('/mail/compose', [LeadMailInboxController::class, 'compose'], 'customers.edit');
$router->post('/mail/compose', [LeadMailInboxController::class, 'compose'], 'customers.edit');
$router->post('/mail/folders/ensure-done', [LeadMailInboxController::class, 'ensureDoneFolder'], 'customers.edit');
$router->post('/mail/move', [LeadMailInboxController::class, 'move'], 'customers.edit');
$router->post('/mail/delete', [LeadMailInboxController::class, 'delete'], 'customers.edit');
$router->get('/mail/attachments/assign', [LeadMailInboxController::class, 'assignAttachments'], 'customers.edit');
$router->post('/mail/attachments/assign', [LeadMailInboxController::class, 'assignAttachments'], 'customers.edit');
$router->get('/mail/tender-result', [\App\Http\Controller\WeMailTenderResultController::class, 'index'], 'tenders.edit', tenantReady: true);
$router->post('/mail/tender-result', [\App\Http\Controller\WeMailTenderResultController::class, 'index'], 'tenders.edit', tenantReady: true);
$router->get('/mail/assign/search', [\App\Http\Controller\WeMailAssignmentLookupController::class, 'search'], 'customers.edit');
$router->get('/mail/assign', [LeadMailInboxController::class, 'assignAttachments'], 'customers.edit');
$router->post('/mail/assign', [LeadMailInboxController::class, 'assignAttachments'], 'customers.edit');
$router->get('/system/wemail', [LeadMailInboxController::class, 'wemail'], 'customers.edit');
$router->get('/system/leads/mail-inbox/create', [LeadMailInboxController::class, 'create'], 'customers.edit', true);
$router->post('/system/leads/mail-inbox/create', [LeadMailInboxController::class, 'create'], 'customers.edit', true);
$router->get('/system/leads/mail-accounts', [LeadMailAccountController::class, 'index'], 'customers.edit');
$router->post('/system/leads/mail-accounts/add-mailbox', [LeadMailAccountController::class, 'addMailbox'], 'customers.edit');
$router->post('/system/leads/mail-accounts/update-mailbox', [LeadMailAccountController::class, 'updateMailbox'], 'customers.edit');
$router->post('/system/leads/mail-accounts/remove-mailbox', [LeadMailAccountController::class, 'removeMailbox'], 'customers.edit');
$router->post('/system/leads/mail-accounts/set-default', [LeadMailAccountController::class, 'setDefault'], 'customers.edit');
$router->post('/system/leads/mail-accounts/set-default-sender', [LeadMailAccountController::class, 'setDefaultSender'], 'customers.edit');
$router->post('/system/leads/mail-accounts/disconnect', [LeadMailAccountController::class, 'disconnect'], 'customers.edit');
$router->post('/system/leads/calendar/pull-all', [LeadCalendarActionController::class, 'pullAll'], 'customers.edit');
$router->get('/system/leads/pull', [LeadCalendarActionController::class, 'pull'], 'customers.edit', true);
$router->post('/system/leads/calendar/sync-all', [LeadCalendarActionController::class, 'syncAll'], 'customers.edit');
$router->post('/system/leads/calendar/resync-appointments', [LeadCalendarActionController::class, 'resyncAppointments'], 'customers.edit');
$router->get('/system/leads/sync', [LeadCalendarActionController::class, 'sync'], 'customers.edit', true);
$router->post('/system/leads/recreate-outlook', [LeadCalendarActionController::class, 'recreateOutlook'], 'customers.edit', true);
$router->get('/webhooks/microsoft/lead-calendar', [LeadCalendarIntegrationController::class, 'webhook'], Router::PUBLIC);
$router->post('/webhooks/microsoft/lead-calendar', [LeadCalendarIntegrationController::class, 'webhook'], Router::PUBLIC);
$router->get('/cron/lead-calendar-sync', [LeadCalendarIntegrationController::class, 'cron'], Router::PUBLIC);
$router->get('/cron/lead-calendar-sync/index.php', [LeadCalendarIntegrationController::class, 'cron'], Router::PUBLIC);
$router->get('/public/cron/lead-calendar-sync/index.php', [LeadCalendarIntegrationController::class, 'cron'], Router::PUBLIC);
$router->post('/system/leads/document-upload', [LeadDocumentController::class, 'upload'], 'customers.edit', true);
$router->get('/system/leads/document-download', [LeadDocumentController::class, 'download'], 'customers.view', true);
$router->post('/system/leads/document-delete', [LeadDocumentController::class, 'delete'], 'customers.edit', true);
$router->get('/system/leads/pdf', [LeadDocumentController::class, 'pdf'], 'customers.view', true);
$router->get('/system/leads/pdf-with-documents', [LeadDocumentController::class, 'pdfWithDocuments'], 'customers.view', true);
$router->get('/system/leads/send-internal', [LeadInternalMailController::class, 'show'], 'offers.mail', true);
$router->post('/system/leads/send-internal', [LeadInternalMailController::class, 'send'], 'offers.mail', true);
$router->get('/system/leads/send-external', [LeadExternalMailController::class, 'show'], 'offers.mail', true);
$router->post('/system/leads/send-external', [LeadExternalMailController::class, 'send'], 'offers.mail', true);
$router->get('/system/leads/link-search', [LeadLinkController::class, 'search'], 'customers.view', true);
$router->get('/system/leads/email-import', [LeadEmailImportController::class, 'show'], 'customers.edit', true);
$router->post('/system/leads/email-import', [LeadEmailImportController::class, 'import'], 'customers.edit', true);
$router->get('/system/leads/microsoft/connect', [LeadMicrosoftOAuthController::class, 'connect'], Router::LOGIN);
$router->get('/system/leads/microsoft/callback', [LeadMicrosoftOAuthController::class, 'callback'], Router::LOGIN);
$router->post('/system/leads/microsoft/disconnect', [LeadMicrosoftOAuthController::class, 'disconnect'], Router::LOGIN);
$router->get('/system/leads/outlook-inbox', [LeadOutlookInboxController::class, 'index'], 'customers.edit', true);
$router->get('/system/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit'], 'customers.edit', true);
$router->post('/system/leads/outlook-inbox/edit', [LeadOutlookInboxController::class, 'edit'], 'customers.edit', true);
$router->post('/system/leads/outlook-inbox/ignore', [LeadOutlookInboxController::class, 'ignore'], 'customers.edit', true);
$router->post('/system/leads/outlook-inbox/refresh', [LeadOutlookInboxController::class, 'refresh'], 'customers.edit', true);
$router->get('/system/offers/statistik/kunden.xlsx', [\App\Http\Controller\OfferTypeStatisticsController::class, 'exportCustomers'], ['offers.view','offers.analytics'], tenantReady: true);
$router->get('/system/offers/statistik/angebote.xlsx', [\App\Http\Controller\OfferTypeStatisticsController::class, 'exportOffers'], ['offers.view','offers.analytics'], tenantReady: true);
$router->get('/system/offers/statistik/angebote', [\App\Http\Controller\OfferTypeStatisticsController::class, 'offers'], ['offers.view','offers.analytics'], tenantReady: true);
$router->get('/system/offers/statistik', [\App\Http\Controller\OfferTypeStatisticsController::class, 'index'], ['offers.view','offers.analytics'], tenantReady: true);
// Paket C-II-d d2 (decision D7, 25.11.2026): tenant offer mode via TenantOfferReportScope.
$router->get('/system/offers/analysis', [\App\Http\Controller\CommercialStatusAnalysisController::class, 'offers'], ['offers.view','offers.analytics'], tenantReady: true);
$router->get('/system/tenders/analysis/kunden.xlsx', [\App\Http\Controller\CommercialStatusAnalysisController::class, 'exportTenderCustomers'], ['tenders.view','tenders.analytics'], tenantReady: true);
$router->get('/system/tenders/analysis/kategorien.xlsx', [\App\Http\Controller\CommercialStatusAnalysisController::class, 'exportTenderCategories'], ['tenders.view','tenders.analytics'], tenantReady: true);
$router->get('/system/settings/tender-categories', [\App\Http\Controller\TenderCategorySettingsController::class, 'index'], ['tenders.view','offers.templates'], tenantReady: true);
$router->post('/system/settings/tender-categories', [\App\Http\Controller\TenderCategorySettingsController::class, 'index'], ['tenders.view','tenders.edit','offers.templates'], tenantReady: true);
$router->get('/system/tenders/analysis', [\App\Http\Controller\CommercialStatusAnalysisController::class, 'tenders'], ['tenders.view','tenders.analytics'], tenantReady: true);
$router->get('/system/offers', [\App\Http\Controller\OfferReadController::class, 'index'], Router::LOGIN, tenantReady: true);
$router->post('/system/offers/assign-default-sales', [\App\Http\Controller\TenantOfferSalesDefaultsController::class, 'apply'], 'offers.edit', tenantReady: true);
$router->get('/angebot/contact-photo', [PublicOfferAssetController::class, 'contactPhoto'], Router::PUBLIC);
$router->get('/angebot/download', [PublicOfferAssetController::class, 'download'], Router::PUBLIC);
$router->get('/system/offers/show', [\App\Http\Controller\OfferReadController::class, 'show'], Router::LOGIN, tenantReady: true);
$router->get('/system/offers/approval', [\App\Http\Controller\TenantOfferOperationController::class, 'approval'], Router::LOGIN, tenantReady: true);
$router->get('/system/offers/approval/pdf', [\App\Http\Controller\TenantOfferPdfController::class, 'approval'], 'offers.view', tenantReady: true);
$router->get('/system/offers/pdf', [\App\Http\Controller\TenantOfferPdfController::class, 'open'], 'offers.view', tenantReady: true);
$router->get('/system/offers/pdf-archives', [\App\Http\Controller\TenantOfferArchiveController::class, 'index'], 'offers.view', tenantReady: true);
$router->get('/system/offers/download-log', [\App\Http\Controller\TenantOfferDownloadLogController::class, 'index'], 'offers.view', tenantReady: true);
$router->get('/system/offers/documents', [\App\Http\Controller\TenantOfferDocumentsController::class, 'index'], 'offers.view', tenantReady: true);
$router->get('/system/offers/send-mail', [\App\Http\Controller\TenantOfferOperationController::class, 'mail'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/send-mail', [\App\Http\Controller\TenantOfferOperationController::class, 'mail'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/send-mail/reconcile', [\App\Http\Controller\TenantOfferOperationController::class, 'reconcile'], 'offers.mail', tenantReady: true);
$router->get('/system/offers/send-link-mail', [\App\Http\Controller\TenantOfferPublicLinkController::class, 'index'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/send-link-mail', [\App\Http\Controller\TenantOfferPublicLinkController::class, 'index'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/send-link-mail/deliver', [\App\Http\Controller\TenantOfferPublicLinkController::class, 'deliver'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/customer-link', [\App\Http\Controller\TenantOfferPublicLinkController::class, 'open'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/send-link-mail/reconcile', [\App\Http\Controller\TenantOfferPublicLinkController::class, 'reconcile'], 'offers.mail', tenantReady: true);
// Paket C-II-d d5 (decision D10, 25.11.2026): tenant offer access in OfferDiagnosticService::freightPdfCheck.
$router->get('/system/offers/freight-pdf-check', [OfferController::class, 'freightPdfCheck'], 'offers.view', tenantReady: true);
$router->post('/system/offers/freight-pdf-check', [OfferController::class, 'freightPdfCheck'], 'offers.view', tenantReady: true);
$router->get('/system/offers/load-block-check', [OfferController::class, 'loadBlockCheck'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/contact-asset', [\App\Http\Controller\TenantOfferContactAssetController::class, 'open'], 'offers.view', tenantReady: true);
$router->get('/system/offers/customer-search', [\App\Http\Controller\TenantOfferLookupController::class, 'customers'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/contact-search', [\App\Http\Controller\TenantOfferLookupController::class, 'contacts'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/address-search', [\App\Http\Controller\TenantOfferLookupController::class, 'addresses'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/status-update', [\App\Http\Controller\TenantOfferStatusController::class, 'update'], Router::LOGIN, tenantReady: true);
$router->get('/system/tenders/sales-potential', [\App\Http\Controller\TenderSalesPotentialController::class, 'edit'], ['tenders.view','tenders.edit','tenders.sales_potential']);
$router->post('/system/tenders/sales-potential', [\App\Http\Controller\TenderSalesPotentialController::class, 'edit'], ['tenders.view','tenders.edit','tenders.sales_potential']);
// Decision A2 (26.11.2026): the sales potential right is checked inside (legacy: global permission in OfferSalesPotentialEditService; tenant path: tenant action right).
$router->get('/system/offers/sales-potential', [\App\Http\Controller\TenantOfferSalesPotentialController::class, 'edit'], ['offers.view','offers.edit'], tenantReady: true);
$router->post('/system/offers/sales-potential', [\App\Http\Controller\TenantOfferSalesPotentialController::class, 'edit'], ['offers.view','offers.edit'], tenantReady: true);
$router->post('/system/offers/operational-data', [\App\Http\Controller\TenantOfferOperationalDataController::class, 'update'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/approval/request', [\App\Http\Controller\TenantOfferOperationController::class, 'request'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/approval/approve', [\App\Http\Controller\TenantOfferOperationController::class, 'approve'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/approval/reject', [\App\Http\Controller\TenantOfferOperationController::class, 'reject'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/duplicate', [\App\Http\Controller\TenantOfferCloneController::class, 'duplicate'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/duplicate', [\App\Http\Controller\TenantOfferCloneController::class, 'duplicate'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/reuse-logistics', [OfferController::class, 'reuseLogistics'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/reuse-logistics', [OfferController::class, 'reuseLogistics'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/reuse-logistics-targets', [OfferController::class, 'reuseLogisticsTargets'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/create-version', [\App\Http\Controller\TenantOfferCloneController::class, 'version'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/create-version', [\App\Http\Controller\TenantOfferCloneController::class, 'version'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/hide', [\App\Http\Controller\TenantOfferTrashController::class, 'hide'], Router::LOGIN, tenantReady: true);
$router->post('/system/offers/restore', [\App\Http\Controller\TenantOfferTrashController::class, 'restore'], Router::LOGIN, tenantReady: true);
$router->post('/system/offers/blocks-finish-all', [\App\Http\Controller\TenantOfferBlocksFinishController::class, 'finish'], 'offers.edit', tenantReady: true);
// Nutzerauftrag 11.11.2026: Preiserhöhung je Angebot; Mandantenaktion „edit“ und Sperre werden im Service live geprüft.
$router->get('/system/offers/price-increase', [\App\Http\Controller\OfferPriceIncreaseController::class, 'index'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/price-increase', [\App\Http\Controller\OfferPriceIncreaseController::class, 'index'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/customer-contact/create', [OfferController::class, 'customerContactCreate'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/customer-contact/create', [OfferController::class, 'customerContactCreate'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/customer-contact/signature-extract', [\App\Http\Controller\ContactSignatureController::class, 'offer'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/customer-internal-note', [\App\Http\Controller\TenantOfferLookupController::class, 'note'], 'customers.view', tenantReady: true);
$router->post('/system/offers/comment-create', [\App\Http\Controller\TenantOfferCommentController::class, 'create'], Router::LOGIN, tenantReady: true);
$router->post('/system/offers/note-create', [\App\Http\Controller\TenantOfferNoteController::class, 'create'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/load-block-group', [OfferController::class, 'loadBlockGroup'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/load-block', [OfferController::class, 'loadBlock'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/load-block', [OfferController::class, 'loadBlock'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/ensure-default-blocks', [OfferController::class, 'ensureDefaultBlocks'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/remove-block', [OfferController::class, 'removeBlock'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/clear-blocks', [OfferController::class, 'clearBlocks'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/renumber-blocks', [OfferController::class, 'renumberBlocks'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/renumber-blocks', [OfferController::class, 'renumberBlocks'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/move-block', [OfferController::class, 'moveBlock'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/move-block', [OfferController::class, 'moveBlock'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/service-groups', [\App\Http\Controller\OfferServiceGroupController::class, 'index'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/service-groups', [\App\Http\Controller\OfferServiceGroupController::class, 'index'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/load-block-template', [OfferController::class, 'loadBlockTemplate'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/source-mail-attach', [\App\Http\Controller\TenantOfferSourceMailImportController::class, 'attach'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/source-mail-attach', [\App\Http\Controller\TenantOfferSourceMailImportController::class, 'attach'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/source-mail-download', [\App\Http\Controller\TenantOfferSourceMailController::class, 'download'], 'offers.view', tenantReady: true);
$router->get('/system/offers/lead-document-download', [\App\Http\Controller\TenantOfferLeadDocumentController::class, 'download'], 'offers.view', tenantReady: true);
$router->get('/system/offers/customer-document-download', [\App\Http\Controller\TenantOfferCustomerDocumentController::class, 'download'], 'offers.view', tenantReady: true);
$router->get('/system/offers/customer-letter-pdf', [\App\Http\Controller\TenantOfferCustomerLetterController::class, 'pdf'], 'offers.view', tenantReady: true);
$router->post('/system/offers/related-document-delete', [\App\Http\Controller\TenantOfferRelatedDocumentDeleteController::class, 'delete'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/pdf-download', [\App\Http\Controller\TenantOfferPdfController::class, 'download'], 'offers.view', tenantReady: true);
$router->get('/system/offers/pdf-archive-download', [\App\Http\Controller\TenantOfferArchiveController::class, 'download'], 'offers.view', tenantReady: true);
$router->get('/system/offers/cooperation-edit', [\App\Http\Controller\CooperationEditController::class, 'edit'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/cooperation-edit', [\App\Http\Controller\CooperationEditController::class, 'edit'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/cooperation-mail', [\App\Http\Controller\CooperationMailController::class, 'send'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/cooperation-mail', [\App\Http\Controller\CooperationMailController::class, 'send'], 'offers.mail', tenantReady: true);
$router->get('/system/offers/cooperation-create', [\App\Http\Controller\TenantOfferCooperationCreateController::class, 'create'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/cooperation-create', [\App\Http\Controller\TenantOfferCooperationCreateController::class, 'create'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/cooperation-pdf', [\App\Http\Controller\TenantOfferCooperationPdfController::class, 'open'], 'offers.view', tenantReady: true);
$router->post('/system/offers/cooperation-delete', [\App\Http\Controller\TenantOfferCooperationController::class, 'delete'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/send-internal-mail', [\App\Http\Controller\TenantOfferInternalDeliveryController::class, 'index'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/send-internal-mail', [\App\Http\Controller\TenantOfferInternalDeliveryController::class, 'index'], 'offers.mail', tenantReady: true);
$router->post('/system/offers/send-internal-mail/reconcile', [\App\Http\Controller\TenantOfferInternalDeliveryController::class, 'reconcile'], 'offers.mail', tenantReady: true);
$router->get('/angebot', [\App\Http\Controller\OfferPortalController::class, 'index'], Router::PUBLIC, tenantReady: true);
$router->post('/angebot', [\App\Http\Controller\OfferPortalController::class, 'index'], Router::PUBLIC, tenantReady: true);
$router->post('/angebot/access', [\App\Http\Controller\TenantPublicOfferController::class, 'access'], Router::PUBLIC, tenantReady: true);
$router->get('/system/offers/trash', [\App\Http\Controller\TenantOfferTrashController::class, 'index'], ['offers.view','offers.trash'], tenantReady: true);
$router->get('/system/offers/price-requests', [OfferController::class, 'priceRequests'], 'offers.view', tenantReady: true);
$router->get('/system/offers/price-requests/create', [OfferController::class, 'priceRequestCreate'], 'offers.edit', tenantReady: true);
// Frachttabelle erzeugen (Nutzerauftrag 25.11.2026): offers.view + Mandantenaktion price_requests.view (Prüfung im Controller);
// Vorlagen speichern/löschen zusätzlich offers.edit (Prüfung im Controller, da die Seite für alle Preisanfragen-Leser offen ist).
$router->get('/system/offers/price-requests/freight-table', [\App\Http\Controller\FreightTableGeneratorController::class, 'index'], 'offers.view', tenantReady: true);
$router->post('/system/offers/price-requests/freight-table/generate', [\App\Http\Controller\FreightTableGeneratorController::class, 'generate'], 'offers.view', tenantReady: true);
$router->post('/system/offers/price-requests/freight-table/preview', [\App\Http\Controller\FreightTableGeneratorController::class, 'preview'], 'offers.view', tenantReady: true);
$router->post('/system/offers/price-requests/freight-table/template-save', [\App\Http\Controller\FreightTableGeneratorController::class, 'saveTemplate'], 'offers.view', tenantReady: true);
$router->post('/system/offers/price-requests/freight-table/template-delete', [\App\Http\Controller\FreightTableGeneratorController::class, 'deleteTemplate'], 'offers.view', tenantReady: true);
$router->get('/system/offers/price-requests/edit', [OfferController::class, 'priceRequestEdit'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/price-requests/show', [OfferController::class, 'priceRequestShow'], 'offers.view', tenantReady: true);
$router->post('/system/offers/price-requests/messages', [PriceRequestConversationController::class, 'create'], ['offers.view', 'offers.edit'], tenantReady: true);
$router->post('/system/offers/price-requests/conversation-status', [PriceRequestConversationController::class, 'status'], ['offers.view', 'offers.edit'], tenantReady: true);
$router->get('/system/offers/price-requests/reject', [OfferController::class, 'priceRequestReject'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/price-requests/reject', [OfferController::class, 'priceRequestReject'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/price-requests/search-for-spot', [OfferController::class, 'priceRequestSearchForSpot'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/price-requests/create-save', [OfferController::class, 'priceRequestCreateSave'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/price-requests/customer-master-address', [OfferController::class, 'priceRequestCustomerMasterAddress'], 'offers.view', tenantReady: true);
$router->post('/system/offers/price-requests/update', [OfferController::class, 'priceRequestUpdate'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/price-requests/respond', [OfferController::class, 'priceRequestRespond'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/price-requests/delete', [OfferController::class, 'priceRequestDelete'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/price-requests/apply-to-spot-block', [OfferController::class, 'priceRequestApplyToSpotBlock'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/price-requests/unlock', [OfferController::class, 'priceRequestUnlock'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/create', [\App\Http\Controller\TenantOfferFormController::class, 'create'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/create', [\App\Http\Controller\TenantOfferFormController::class, 'create'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/edit', [\App\Http\Controller\TenantOfferFormController::class, 'edit'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/edit', [\App\Http\Controller\TenantOfferFormController::class, 'edit'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/block-edit', [OfferController::class, 'blockEdit'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/block-edit', [OfferController::class, 'blockEdit'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/address-ai/extract', [\App\Http\Controller\OfferAddressAiController::class, 'extract'], 'offers.edit', tenantReady: true);
$router->post('/system/offers/loading-import/extract', [\App\Http\Controller\OfferLoadingImportController::class, 'extract'], 'offers.edit', tenantReady: true);
$router->get('/system/offers/cooperations', [\App\Http\Controller\TenantOfferCooperationController::class, 'index'], 'offers.view', tenantReady: true);
$router->get('/system/settings/offers', [OfferSettingsController::class, 'index'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/pdf-templates', [\App\Http\Controller\OfferTemplateLetterheadController::class, 'index'], 'offers.templates', tenantReady: true);
$router->post('/system/settings/pdf-templates', [\App\Http\Controller\OfferTemplateLetterheadController::class, 'index'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/weight-classes', [OfferSettingsController::class, 'weightClasses'], 'offers.tariffs', tenantReady: true);
$router->post('/system/settings/weight-classes', [OfferSettingsController::class, 'weightClasses'], 'offers.tariffs', tenantReady: true);
$router->get('/system/settings/country-regions', [OfferSettingsController::class, 'countryRegions'], 'offers.tariffs', tenantReady: true);
$router->post('/system/settings/country-regions', [OfferSettingsController::class, 'countryRegions'], 'offers.tariffs', tenantReady: true);
$router->get('/system/settings/global-variables', [OfferSettingsController::class, 'globalVariables'], 'offers.templates', tenantReady: true);
$router->post('/system/settings/global-variables', [OfferSettingsController::class, 'globalVariables'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/warehouse-logistics', [OfferSettingsController::class, 'warehouseLogistics'], 'settings.manage');
$router->post('/system/settings/warehouse-logistics', [OfferSettingsController::class, 'warehouseLogistics'], 'settings.manage');
$router->get('/system/settings/offer-validation', [OfferSettingsController::class, 'offerValidation'], 'settings.view');
$router->post('/system/settings/offer-validation', [OfferSettingsController::class, 'offerValidation'], 'settings.edit');
$router->get('/system/settings/freight-price-units', [\App\Http\Controller\FreightPriceUnitController::class, 'index'], 'offers.tariffs', tenantReady: true);
$router->post('/system/settings/freight-price-units', [\App\Http\Controller\FreightPriceUnitController::class, 'index'], 'offers.tariffs', tenantReady: true);
$router->get('/system/settings/bulkiness-units', [\App\Http\Controller\FreightBulkinessUnitController::class, 'index'], 'offers.tariffs', tenantReady: true);
$router->post('/system/settings/bulkiness-units', [\App\Http\Controller\FreightBulkinessUnitController::class, 'index'], 'offers.tariffs', tenantReady: true);
$router->get('/system/settings/package-sizes', [OfferSettingsController::class, 'packageSizes'], 'offers.tariffs', tenantReady: true);
$router->post('/system/settings/package-sizes', [OfferSettingsController::class, 'packageSizes'], 'offers.tariffs', tenantReady: true);
$router->get('/system/settings/sectors', [OfferSettingsController::class, 'sectors'], 'offers.blocks', tenantReady: true);
$router->post('/system/settings/sectors', [OfferSettingsController::class, 'sectors'], 'offers.blocks', tenantReady: true);
$router->get('/system/settings/service-parameters', [\App\Http\Controller\OfferServiceParameterController::class, 'index'], 'offers.services', tenantReady: true);
$router->post('/system/settings/service-parameters', [\App\Http\Controller\OfferServiceParameterController::class, 'index'], 'offers.services', tenantReady: true);
$router->get('/system/settings/service-categories', [OfferSettingsController::class, 'serviceCategories'], 'offers.services', tenantReady: true);
$router->post('/system/settings/service-categories', [OfferSettingsController::class, 'serviceCategories'], 'offers.services', tenantReady: true);
$router->get('/system/settings/offer-statuses', [OfferSettingsController::class, 'offerStatuses'], 'offers.templates', tenantReady: true);
$router->post('/system/settings/offer-statuses', [OfferSettingsController::class, 'offerStatuses'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/offer-rejection-reasons', [OfferSettingsController::class, 'offerRejectionReasons'], 'offers.templates', tenantReady: true);
$router->post('/system/settings/offer-rejection-reasons', [OfferSettingsController::class, 'offerRejectionReasons'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/freight-costs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->post('/system/settings/freight-costs', [OfferSettingsController::class, 'offerScopedFreightNotice'], 'offers.tariffs');
$router->get('/system/settings/text-templates', [OfferSettingsController::class, 'textTemplates'], 'offers.templates', tenantReady: true);
$router->post('/system/settings/text-templates', [OfferSettingsController::class, 'textTemplates'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/intermodal', [\App\Http\Controller\IntermodalSettingsController::class, 'index'], 'offers.templates');
$router->post('/system/settings/intermodal', [\App\Http\Controller\IntermodalSettingsController::class, 'index'], 'offers.templates');
$router->get('/system/settings/intermodal-terminals', [OfferSettingsController::class, 'intermodalTerminals'], 'offers.templates', tenantReady: true);
$router->post('/system/settings/intermodal-terminals', [OfferSettingsController::class, 'intermodalTerminals'], 'offers.templates', tenantReady: true);
$router->get('/system/settings/offer-structure', [OfferSettingsController::class, 'offerStructure'], 'settings.view', tenantReady: true);
$router->post('/system/settings/offer-structure', [OfferSettingsController::class, 'offerStructure'], 'settings.edit', tenantReady: true);

$router->get('/system/tenders/portals', [\App\Http\Controller\TenderPortalController::class, 'index'], 'tenders.view', true);
$router->post('/system/tenders/portals', [\App\Http\Controller\TenderPortalController::class, 'index'], ['tenders.view','tenders.edit'], true);
$router->get('/system/tenders/portals/customers', [\App\Http\Controller\TenderPortalController::class, 'customers'], 'tenders.view', true);
$router->post('/system/tenders/portals/login', [\App\Http\Controller\TenderPortalController::class, 'login'], ['tenders.view','tenders.edit'], true);
$router->post('/system/tenders/portals/credentials', [\App\Http\Controller\TenderPortalController::class, 'credentials'], ['tenders.view','tenders.credentials.reveal'], true);
$router->get('/cron/tender-portal-reminders', [SystemCronController::class, 'tenderPortalReminders'], Router::PUBLIC, true);

$router->get('/system/tenders/customer-search', [\App\Http\Controller\TenantTenderController::class, 'customers'], ['tenders.view','tenders.edit'], true);
$router->get('/system/tenders/contact-search', [\App\Http\Controller\TenantTenderController::class, 'contacts'], ['tenders.view','tenders.edit'], true);
$router->get('/system/tenders/portal-options', [\App\Http\Controller\TenantTenderController::class, 'portals'], ['tenders.view','tenders.edit'], true);
$router->get('/system/tenders/processor-search', [\App\Http\Controller\TenantTenderController::class, 'processors'], ['tenders.view','tenders.edit'], true);

$router->get('/system/tenders/overview-pdf', [\App\Http\Controller\TenantTenderOverviewController::class, 'pdf'], 'tenders.view', true);
$router->post('/system/tenders/overview-pdf', [\App\Http\Controller\TenantTenderOverviewController::class, 'pdf'], 'tenders.view', true);
$router->get('/system/tenders/overview-send', [\App\Http\Controller\TenantTenderOverviewController::class, 'send'], ['tenders.view','tenders.edit'], true);
$router->post('/system/tenders/overview-send', [\App\Http\Controller\TenantTenderOverviewController::class, 'send'], ['tenders.view','tenders.edit'], true);
$router->get('/system/tenders/result-text', [\App\Http\Controller\TenantTenderResultTextController::class, 'index'], 'tenders.view', true);
$router->post('/system/tenders/result-text', [\App\Http\Controller\TenantTenderResultTextController::class, 'index'], 'tenders.edit', true);
$router->post('/system/tenders/customer-originals', [\App\Http\Controller\TenderCustomerOriginalController::class, 'select'], ['tenders.view','tenders.edit','customers.view'], true);
$router->get('/system/tenders/documents', [\App\Http\Controller\TenantTenderDocumentController::class, 'index'], 'tenders.view', true);
$router->get('/system/tenders/approval-package', [\App\Http\Controller\TenantTenderApprovalPackageController::class,'download'], 'tenders.view', true);
$router->get('/system/tenders/archive-download', [\App\Http\Controller\TenantTenderArchiveController::class,'download'], 'tenders.view', true);
$router->get('/system/tenders/delivery', [\App\Http\Controller\TenantTenderDeliveryController::class,'index'], 'tenders.view', true);
$router->post('/system/tenders/delivery', [\App\Http\Controller\TenantTenderDeliveryController::class,'index'], 'tenders.view', true);
$router->post('/system/tenders/delivery/preview', [\App\Http\Controller\TenantTenderDeliveryController::class,'preview'], 'tenders.view', true);
// Nutzerauftrag 30.11.2026: Versandbestätigung (PDF) je Versand bzw. manuell erfasster Abgabe.
$router->get('/system/tenders/submission-confirmation', [\App\Http\Controller\TenantTenderSubmissionConfirmationController::class,'download'], 'tenders.view', true);
$router->get('/system/tenders/public-links', [\App\Http\Controller\TenantTenderPublicLinkController::class,'index'], 'tenders.view', true);
$router->post('/system/tenders/public-links', [\App\Http\Controller\TenantTenderPublicLinkController::class,'index'], 'tenders.view', true);
// Shared public customer portal: each resource retains its own authorization.
$router->get('/portal', [\App\Http\Controller\CustomerPortalController::class,'index'], Router::PUBLIC, true);
$router->get('/portal/tender', [\App\Http\Controller\TenantTenderPublicLinkController::class,'page'], Router::PUBLIC, true);
$router->post('/portal/tender/access', [\App\Http\Controller\TenantTenderPublicLinkController::class,'access'], Router::PUBLIC, true);
$router->get('/portal/tender/download', [\App\Http\Controller\TenantTenderPublicLinkController::class,'download'], Router::PUBLIC, true);
$router->get('/tender/package', [\App\Http\Controller\TenantTenderPublicLinkController::class,'page'], Router::PUBLIC, true);
$router->post('/tender/package-access', [\App\Http\Controller\TenantTenderPublicLinkController::class,'access'], Router::PUBLIC, true);
$router->get('/tender/package-download', [\App\Http\Controller\TenantTenderPublicLinkController::class,'download'], Router::PUBLIC, true);
$router->get('/system/tenders/approvals', [\App\Http\Controller\TenantTenderApprovalInboxController::class,'index'], 'tenders.view', true);
$router->post('/system/tenders/participation', [\App\Http\Controller\TenantTenderParticipationController::class,'change'], 'tenders.edit', true);
$router->post('/system/tenders/status', [\App\Http\Controller\TenantTenderStatusController::class,'change'], 'tenders.edit', true);
$router->get('/system/tenders/approval-workflow', [\App\Http\Controller\TenantTenderApprovalController::class,'index'], 'tenders.view', true);
$router->post('/system/tenders/approval-workflow', [\App\Http\Controller\TenantTenderApprovalController::class,'index'], 'tenders.view', true);
$router->get('/system/tenders/approval-check', [\App\Http\Controller\TenantTenderApprovalCheckController::class,'index'], 'tenders.view', true);
$router->get('/system/tenders/request-history', [\App\Http\Controller\TenantTenderRequestHistoryController::class,'index'], 'tenders.view', true);
$router->get('/system/tenders/inbox', [\App\Http\Controller\TenantTenderInboxController::class,'index'], 'tenders.view', true);
$router->get('/system/tenders/requests', [\App\Http\Controller\TenantTenderRequestController::class,'index'], 'tenders.view', true);
$router->post('/system/tenders/requests', [\App\Http\Controller\TenantTenderRequestController::class,'index'], ['tenders.view','tenders.edit'], true);
$router->get('/system/tenders/request-people', [\App\Http\Controller\TenantTenderRequestController::class,'people'], ['tenders.view','tenders.edit'], true);

$tenderGetRoutes = [
    '/system/tenders' => 'index',
    '/system/tenders/show' => 'show',
    '/system/tenders/create' => 'create',
    '/system/tenders/edit' => 'edit',
    '/system/tenders/approval' => 'approval',
    '/system/tenders/final-documents-mail' => 'finalDocumentsMail',
    '/system/tenders/document-download' => 'documentDownload',
    '/system/tenders/document-group-download' => 'documentGroupDownload',
    '/system/tenders/message-attachment-download' => 'messageAttachmentDownload',
    '/system/tenders/note-image' => 'noteImage',
    '/system/tenders/note-edit' => 'noteEdit',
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
    '/system/settings/tender-statuses' => 'statusSettings',
];
$tenderGetAccess = [
    '/system/tenders'=>'tenders.view', '/system/tenders/show'=>'tenders.view',
    '/system/tenders/create'=>'tenders.edit', '/system/tenders/edit'=>'tenders.edit',
    '/system/tenders/approval'=>'tenders.view', '/system/tenders/final-documents-mail'=>'tenders.view',
    '/system/tenders/document-download'=>'tenders.view', '/system/tenders/document-group-download'=>'tenders.view',
    '/system/tenders/message-attachment-download'=>'tenders.view',
    '/system/tenders/note-image'=>'tenders.view',
    '/system/tenders/note-edit'=>'tenders.edit',
    '/tender/request'=>Router::PUBLIC, '/ausschreibung/anfrage'=>Router::PUBLIC,
    '/tender/request-document'=>Router::PUBLIC, '/ausschreibung/dokument'=>Router::PUBLIC,
    '/tender/info-document'=>Router::PUBLIC, '/ausschreibung/info-dokument'=>Router::PUBLIC,
    '/tender/request-attachment'=>Router::PUBLIC, '/ausschreibung/anhang'=>Router::PUBLIC,
    '/tender/final-documents'=>Router::PUBLIC, '/ausschreibung/ergebnisdokumente'=>Router::PUBLIC,
    '/tender/final-document'=>Router::PUBLIC, '/ausschreibung/ergebnisdokument'=>Router::PUBLIC,
    '/cron/tender-reminders'=>Router::PUBLIC,
    '/system/settings/tender-statuses'=>['tenders.view','offers.templates'],
];
foreach ($tenderGetRoutes as $routePath => $method) {
    if (!array_key_exists($routePath, $tenderGetAccess)) { throw new RuntimeException('Tender-GET-Route ohne Access-Deklaration: '.$routePath); }
    if($method==='remindersCron'){$router->get($routePath,[SystemCronController::class,'tenderReminders'],Router::PUBLIC,true);continue;}
    if($method==='documentGroupDownload'){$router->get($routePath,[\App\Http\Controller\TenantTenderDocumentController::class,'groupDownload'],$tenderGetAccess[$routePath],true);continue;}
    if($method==='documentDownload'){$router->get($routePath,[\App\Http\Controller\TenantTenderDocumentController::class,'download'],$tenderGetAccess[$routePath],true);continue;}
    if(in_array($method,['noteEdit','noteImage'],true)){$router->get($routePath,[\App\Http\Controller\TenantTenderNoteController::class,$method],$tenderGetAccess[$routePath],true);continue;}
    $tenantTender=in_array($method,['index','show','create','edit'],true);
    // Grundmandant GM-1 (25.11.2026): the shared tender status catalogue is tenant-ready (listed in TenantBaseCatalog).
    $router->get($routePath, [$tenantTender?\App\Http\Controller\TenantTenderController::class:TenderController::class, $method], $tenderGetAccess[$routePath], $tenantTender||$routePath==='/system/settings/tender-statuses');
}

$router->get('/system/tenders/trash', [\App\Http\Controller\TenantTenderDeleteController::class, 'index'], Router::LOGIN, true);
$router->post('/system/tenders/restore', [\App\Http\Controller\TenantTenderDeleteController::class, 'restore'], Router::LOGIN, true);

$tenderPostRoutes = [
    '/system/tenders/create' => 'create',
    '/system/tenders/edit' => 'edit',
    '/system/tenders/credentials' => 'credentials',
    '/system/tenders/delete' => 'delete',
    '/system/tenders/document-upload' => 'documentUpload',
    '/system/tenders/document-delete' => 'documentDelete',
    '/system/tenders/note-create' => 'noteCreate',
    '/system/tenders/note-update' => 'noteUpdate',
    '/system/tenders/note-delete' => 'noteDelete',
    '/system/tenders/note-image-upload' => 'noteImageUpload',
    '/system/tenders/send-approval' => 'sendApproval',
    '/system/tenders/send-final-documents' => 'sendFinalDocuments',
    '/system/tenders/document-portal-upload' => 'documentPortalUpload',
    '/system/tenders/request-create' => 'requestCreate',
    '/system/tenders/request-resend' => 'requestResend',
    '/system/tenders/request-delete' => 'requestDelete',
    '/system/tenders/request-update' => 'requestUpdate',
    '/system/tenders/request-documents-update' => 'requestDocumentsUpdate',
    '/system/tenders/request-message' => 'requestMessage',
    '/system/tenders/request-result' => 'requestResult',
    '/system/tenders/reminder-save' => 'reminderSave',
    '/system/tenders/reminder-delete' => 'reminderDelete',
    '/tender/request' => 'publicRequest',
    '/ausschreibung/anfrage' => 'publicRequest',
    '/system/settings/tender-statuses' => 'statusSettings',
];
$tenderPostAccess = [
    '/system/tenders/create'=>'tenders.edit', '/system/tenders/edit'=>'tenders.edit',
    '/system/tenders/credentials'=>['tenders.view','tenders.credentials.reveal'],
    '/system/tenders/delete'=>[Router::SUPERADMIN,'tenders.edit'],
    '/system/tenders/document-upload'=>'tenders.edit', '/system/tenders/document-delete'=>'tenders.edit',
    '/system/tenders/note-create'=>'tenders.edit', '/system/tenders/note-update'=>'tenders.edit',
    '/system/tenders/note-delete'=>'tenders.edit',
    '/system/tenders/note-image-upload'=>'tenders.edit',
    '/system/tenders/send-approval'=>'tenders.edit', '/system/tenders/send-final-documents'=>'tenders.edit',
    '/system/tenders/document-portal-upload'=>'tenders.edit', '/system/tenders/request-create'=>'tenders.edit',
    '/system/tenders/request-resend'=>'tenders.edit', '/system/tenders/request-delete'=>'tenders.edit',
    '/system/tenders/request-update'=>'tenders.edit', '/system/tenders/request-documents-update'=>'tenders.edit',
    '/system/tenders/request-message'=>'tenders.edit', '/system/tenders/request-result'=>'tenders.edit',
    '/system/tenders/reminder-save'=>'tenders.edit', '/system/tenders/reminder-delete'=>'tenders.edit',
    '/tender/request'=>Router::PUBLIC, '/ausschreibung/anfrage'=>Router::PUBLIC,
    '/system/settings/tender-statuses'=>['tenders.view','tenders.edit','offers.templates'],
];
foreach ($tenderPostRoutes as $routePath => $method) {
    if($method==='delete'){$router->post($routePath,[\App\Http\Controller\TenantTenderDeleteController::class,'delete'],Router::LOGIN,true);continue;}
    if($method==='credentials'){$router->post($routePath,[\App\Http\Controller\TenantTenderPortalController::class,'tenderCredentials'],$tenderPostAccess[$routePath],true);continue;}
    if(in_array($method,['reminderSave','reminderDelete'],true)){$router->post($routePath,[\App\Http\Controller\TenantTenderReminderController::class,$method==='reminderSave'?'save':'delete'],$tenderPostAccess[$routePath],true);continue;}
    if (!array_key_exists($routePath, $tenderPostAccess)) { throw new RuntimeException('Tender-POST-Route ohne Access-Deklaration: '.$routePath); }
    if($method==='documentDelete'){$router->post($routePath,[\App\Http\Controller\TenantTenderDocumentController::class,'remove'],$tenderPostAccess[$routePath],true);continue;}
    if($method==='documentUpload'){$router->post($routePath,[\App\Http\Controller\TenantTenderDocumentController::class,'upload'],$tenderPostAccess[$routePath],true);continue;}
    if(in_array($method,['noteCreate','noteUpdate','noteDelete','noteImageUpload'],true)){$router->post($routePath,[\App\Http\Controller\TenantTenderNoteController::class,$method],$tenderPostAccess[$routePath],true);continue;}
    $tenantTender=in_array($method,['create','edit'],true);
    $router->post($routePath, [$tenantTender?\App\Http\Controller\TenantTenderController::class:TenderController::class, $method], $tenderPostAccess[$routePath], $tenantTender||$routePath==='/system/settings/tender-statuses');
}

$router->get('/system/revenue', [RevenueController::class, 'overview'], 'revenue.view', true);
$router->get('/system/revenue/overview', [RevenueController::class, 'overview'], 'revenue.view', true);
$router->get('/system/revenue/bookings', [RevenueController::class, 'bookings'], 'revenue.view', true);
$router->get('/system/revenue/bookings/show', [RevenueController::class, 'bookingShow'], 'revenue.view', true);
$router->get('/system/revenue/mappings', [RevenueController::class, 'mappings'], 'revenue.manage', true);
$router->get('/system/revenue/mapping-edit', [RevenueController::class, 'mappingEdit'], 'revenue.manage', true);
$router->get('/system/revenue/mapping-save', [RevenueController::class, 'mappingSave'], 'revenue.manage', true);
$router->post('/system/revenue/mapping-save', [RevenueController::class, 'mappingSave'], 'revenue.manage', true);
$router->get('/system/revenue/customer-mappings', [RevenueController::class, 'customerMappings'], 'revenue.manage', true);
$router->get('/system/revenue/customer-mapping-save', [RevenueController::class, 'customerMappingSave'], 'revenue.manage', true);
$router->post('/system/revenue/customer-mapping-save', [RevenueController::class, 'customerMappingSave'], 'revenue.manage', true);
$router->get('/system/revenue/customer-mapping-disable', [RevenueController::class, 'customerMappingDisable'], 'revenue.manage', true);
$router->post('/system/revenue/customer-mapping-disable', [RevenueController::class, 'customerMappingDisable'], 'revenue.manage', true);
$router->post('/system/revenue/translogica-read', [RevenueController::class, 'translogicaRead'], 'revenue.manage', true);
$router->get('/system/revenue/customer-search', [RevenueController::class, 'customerSearch'], 'revenue.view', true);
$router->get('/system/revenue/customer-addresses', [RevenueController::class, 'customerAddresses'], 'revenue.view', true);
// Nutzerauftrag 17.11.2026: Budgetplanung. Zugriff: budget.view/budget.manage oder manuelle Abteilungszuordnung,
// geprüft in BudgetAccess (aktueller Mandant mit freigeschalteter Budgetplanung).
// Nutzerauftrag 18.11.2026: eigener Bereich „Controlling“ unter /system/controlling/budget; die bisherigen
// Adressen unter /system/revenue/budget leiten nur noch per GET dorthin weiter.
$router->get('/system/controlling/budget', [\App\Http\Controller\BudgetController::class, 'overview'], Router::LOGIN);
$router->get('/system/controlling/budget/department', [\App\Http\Controller\BudgetController::class, 'department'], Router::LOGIN);
$router->post('/system/controlling/budget/department', [\App\Http\Controller\BudgetController::class, 'save'], Router::LOGIN);
// Nutzerauftrag 23.11.2026: Excel-Import der Budgetvorlage als Vorschau in der Erfassung (gespeichert wird erst mit „Speichern“).
// Zugriff wie Speichern: Bearbeiter der Abteilung, budget.manage, Superadmin – geprüft über BudgetAccess::canEditDepartment().
$router->post('/system/controlling/budget/import', [\App\Http\Controller\BudgetController::class, 'import'], Router::LOGIN);
$router->post('/system/controlling/budget/reopen', [\App\Http\Controller\BudgetController::class, 'reopen'], 'budget.manage');
$router->get('/system/controlling/budget/export', [\App\Http\Controller\BudgetController::class, 'export'], Router::LOGIN);
// Nutzerauftrag 18.11.2026: „Mail an Bearbeiter“ öffnet den Kampagnen-Editor im Budget-Modus (budget.manage, geprüft im Controller).
$router->get('/system/controlling/budget/mail', [\App\Http\Controller\BudgetNewsletterController::class, 'start'], Router::LOGIN);
// Nutzerauftrag 18.11.2026: Hilfedokument Budgetplanung je Mandant, gepflegt mit budget.manage; Bilder für alle mit Budgetzugriff.
$router->get('/system/controlling/budget/help/edit', [\App\Http\Controller\BudgetHelpController::class, 'edit'], 'budget.manage');
$router->post('/system/controlling/budget/help/save', [\App\Http\Controller\BudgetHelpController::class, 'save'], 'budget.manage');
$router->post('/system/controlling/budget/help/image-upload', [\App\Http\Controller\BudgetHelpController::class, 'upload'], 'budget.manage');
$router->get('/system/controlling/budget/help/image', [\App\Http\Controller\BudgetHelpController::class, 'image'], Router::LOGIN);
$router->get('/system/revenue/budget', [\App\Http\Controller\BudgetController::class, 'legacyRedirect'], Router::LOGIN);
$router->get('/system/revenue/budget/department', [\App\Http\Controller\BudgetController::class, 'legacyRedirect'], Router::LOGIN);
$router->get('/system/settings/budget', [\App\Http\Controller\BudgetController::class, 'settings'], 'budget.manage');
$router->post('/system/settings/budget', [\App\Http\Controller\BudgetController::class, 'settings'], 'budget.manage');


// Personal workspace; each result is checked against its module and object scope.
$router->get('/system/workspace/search', [\App\Http\Controller\WorkspaceController::class, 'search'], Router::LOGIN);
$router->get('/system/workspace/pins', [\App\Http\Controller\WorkspaceController::class, 'pins'], Router::LOGIN);
$router->post('/system/workspace/pins', [\App\Http\Controller\WorkspaceController::class, 'pins'], Router::LOGIN);
$router->get('/system/workspace/today', [\App\Http\Controller\WorkspaceController::class, 'today'], Router::LOGIN);

// Session-local, permission-filtered recent customer navigation.
$router->get('/system/navigation/recent', [\App\Http\Controller\RecentNavigationController::class, 'handle'], 'customers.view');
$router->post('/system/navigation/recent', [\App\Http\Controller\RecentNavigationController::class, 'handle'], 'customers.view');

$router->get('/system/navigation/leads', [\App\Http\Controller\RecentNavigationController::class, 'leads'], 'customers.view');

// Public proof lookup; no login, download capability or customer record access.
$router->get('/check', [\App\Http\Controller\AuthenticityController::class, 'show'], Router::PUBLIC, true);
$router->post('/check/verify', [\App\Http\Controller\AuthenticityController::class, 'verify'], Router::PUBLIC, true);


// Authenticated by the shared cron key inside SystemCronController.
$router->get('/cron/european-holidays', [SystemCronController::class, 'europeanHolidays'], Router::PUBLIC);
$router->get('/cron/european-holidays/index.php', [SystemCronController::class, 'europeanHolidays'], Router::PUBLIC);
$router->get('/public/cron/european-holidays/index.php', [SystemCronController::class, 'europeanHolidays'], Router::PUBLIC);

return $router;
