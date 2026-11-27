<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Http\Router;
use App\Http\Controller\OfferController;
use App\Http\Controller\OfferSettingsController;
use App\Http\Controller\CompanyContactSettingsController;
use App\Http\Controller\CommunicationSettingsController;
use App\Http\Controller\ContactSettingsController;
use App\Http\Controller\MailSettingsController;
use App\Http\Controller\MailTemplateSettingsController;
use App\Http\Controller\DashboardController;
use App\Http\Controller\DesignSettingsController;

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$router = require dirname(__DIR__).'/app/Http/routes.php';
if (!$router instanceof Router) { $fail('routes.php must return a Router'); }

try {
    $router->get('/system/test-without-access', static fn (): string => 'unsafe');
    $fail('new routes without an explicit access declaration must be impossible');
} catch (ArgumentCountError) {
    // Erwartet: Access ist ein Pflichtargument.
}

$reflection = new ReflectionClass($router);
$routesProperty = $reflection->getProperty('routes');
$routes = $routesProperty->getValue($router);
$count = 0;
$publicAdminRoutes = [
    '/system/login', '/system/login/password', '/system/device-verify', '/system/browser-test-access',
    '/system/login/microsoft/start',
    '/system/login/microsoft/callback',
    '/system/login/invite',
    '/system/2fa',
    '/system/device-pairing',
    // Wechselziel verknüpfter Mandantenkonten: leitet nur zur Startseite oder zur Anmeldung weiter.
    '/system/account-links/open',
];
foreach ($routes as $method => $methodRoutes) {
    foreach ($methodRoutes as $path => $definition) {
        $count++;
        $access = $definition['access'] ?? null;
        if ($access === null || $access === '' || $access === []) {
            $fail($method.' '.$path.' has no access declaration');
        }
        $requirements = is_array($access) ? $access : [$access];
        if (str_starts_with($path, '/system/')
            && in_array(Router::PUBLIC, $requirements, true)
            && !in_array($path, $publicAdminRoutes, true)) {
            $fail($method.' '.$path.' must not be declared public');
        }
    }
}
if ($count < 100) { $fail('unexpectedly few declarative routes were loaded'); }

foreach (['/', '/system'] as $dashboardPath) {
    $dashboard = $routes['GET'][$dashboardPath] ?? null;
    if (!is_array($dashboard)) { $fail('GET '.$dashboardPath.' must be declaratively registered'); }
    if (($dashboard['handler'] ?? null) !== [DashboardController::class, 'index']) {
        $fail('GET '.$dashboardPath.' must use DashboardController::index');
    }
    if (($dashboard['access'] ?? null) !== Router::LOGIN) {
        $fail('GET '.$dashboardPath.' must require login');
    }
}

foreach (['GET', 'POST'] as $method) {
    $projectColors = $routes[$method]['/system/settings/project-colors'] ?? null;
    if (!is_array($projectColors)) { $fail($method.' /system/settings/project-colors must be declaratively registered'); }
    if (($projectColors['handler'] ?? null) !== [DesignSettingsController::class, 'projectColors']) {
        $fail($method.' /system/settings/project-colors must use DesignSettingsController::projectColors');
    }
    if (($projectColors['access'] ?? null) !== 'offers.templates') {
        $fail($method.' /system/settings/project-colors must require offers.templates');
    }
}

$communicationRoutes = [
    ['/system/settings/customer-portal', CommunicationSettingsController::class, 'customerPortal', 'offers.templates'],
    ['/system/settings/contact-data-completion', CommunicationSettingsController::class, 'contactDataCompletion', Router::SUPERADMIN],
    ['/system/settings/mail-templates', MailTemplateSettingsController::class, 'index', 'settings.mail'],
];
foreach (['GET', 'POST'] as $method) {
    foreach ($communicationRoutes as [$path, $controller, $action, $access]) {
        $route = $routes[$method][$path] ?? null;
        if (!is_array($route)) { $fail($method.' '.$path.' must be declaratively registered'); }
        if (($route['handler'] ?? null) !== [$controller, $action]) { $fail($method.' '.$path.' uses the wrong controller'); }
        if (($route['access'] ?? null) !== $access) { $fail($method.' '.$path.' uses the wrong access rule'); }
    }
}

foreach (['run'=>'runContactDataCompletion', 'test'=>'testContactDataCompletion', 'report-to-me'=>'reportContactDataCompletion'] as $suffix=>$action) {
    $path = '/system/settings/contact-data-completion/'.$suffix;
    $route = $routes['POST'][$path] ?? null;
    if (!is_array($route) || ($route['handler'] ?? null) !== [CommunicationSettingsController::class, $action] || ($route['access'] ?? null) !== Router::SUPERADMIN) {
        $fail('POST '.$path.' must use the superadmin communication controller');
    }
}

foreach (['GET', 'POST'] as $method) {
    $companyContact = $routes[$method]['/system/settings/company-contact'] ?? null;
    if (!is_array($companyContact)) { $fail($method.' /system/settings/company-contact must be declaratively registered'); }
    if (($companyContact['handler'] ?? null) !== [CompanyContactSettingsController::class, 'index']) {
        $fail($method.' /system/settings/company-contact must use CompanyContactSettingsController::index');
    }
    if (($companyContact['access'] ?? null) !== 'offers.templates') {
        $fail($method.' /system/settings/company-contact must require offers.templates');
    }

    $contacts = $routes[$method]['/system/settings/contacts'] ?? null;
    if (!is_array($contacts)) { $fail($method.' /system/settings/contacts must be declaratively registered'); }
    if (($contacts['handler'] ?? null) !== [ContactSettingsController::class, 'index']) {
        $fail($method.' /system/settings/contacts must use ContactSettingsController::index');
    }
    if (($contacts['access'] ?? null) !== 'offers.blocks') {
        $fail($method.' /system/settings/contacts must require offers.blocks');
    }
}

foreach (['GET', 'POST'] as $method) {
    $mailSettings = $routes[$method]['/system/settings/mail'] ?? null;
    if (!is_array($mailSettings)) { $fail($method.' /system/settings/mail must be declaratively registered'); }
    if (($mailSettings['handler'] ?? null) !== [MailSettingsController::class, 'index']) {
        $fail($method.' /system/settings/mail must use MailSettingsController::index');
    }
    if (($mailSettings['access'] ?? null) !== 'settings.mail') {
        $fail($method.' /system/settings/mail must require settings.mail');
    }
}

$offerRouteExpectations = [
    ['GET', '/system/offers/documents', 'documents', 'offers.view'],
    ['GET', '/system/offers/send-mail', 'sendMail', 'offers.mail'],
    ['POST', '/system/offers/send-mail', 'sendMail', 'offers.mail'],
    ['GET', '/system/offers/send-link-mail', 'sendLinkMail', 'offers.mail'],
    ['POST', '/system/offers/send-link-mail', 'sendLinkMail', 'offers.mail'],
    ['GET', '/system/offers/price-requests/edit', 'priceRequestEdit', 'offers.edit'],
    ['GET', '/system/offers/price-requests/show', 'priceRequestShow', 'offers.view'],
    ['GET', '/system/offers/price-requests/reject', 'priceRequestReject', 'offers.edit'],
    ['POST', '/system/offers/price-requests/reject', 'priceRequestReject', 'offers.edit'],
    ['GET', '/system/offers/price-requests/search-for-spot', 'priceRequestSearchForSpot', 'offers.edit'],
    ['GET', '/system/offers/freight-pdf-check', 'freightPdfCheck', 'offers.view'],
    ['POST', '/system/offers/freight-pdf-check', 'freightPdfCheck', 'offers.view'],
    ['GET', '/system/offers/load-block-check', 'loadBlockCheck', 'offers.edit'],
    ['GET', '/system/offers/customer-search', 'customerSearch', 'offers.edit'],
    ['GET', '/system/offers/contact-search', 'contactSearch', 'offers.edit'],
    ['GET', '/system/offers/address-search', 'addressSearch', 'offers.edit'],
    ['POST', '/system/offers/status-update', 'statusUpdate', 'offers.edit'],
    ['POST', '/system/offers/approval/request', 'approvalRequest', 'offers.edit'],
    ['POST', '/system/offers/approval/approve', 'approvalApprove', 'offers.edit'],
    ['POST', '/system/offers/approval/reject', 'approvalReject', 'offers.edit'],
    ['GET', '/system/offers/duplicate', 'duplicate', 'offers.edit'],
    ['POST', '/system/offers/duplicate', 'duplicate', 'offers.edit'],
    ['GET', '/system/offers/create-version', 'createVersion', 'offers.edit'],
    ['POST', '/system/offers/create-version', 'createVersion', 'offers.edit'],
    ['POST', '/system/offers/hide', 'hide', 'offers.view'],
    ['POST', '/system/offers/restore', 'restore', 'offers.view'],
    ['POST', '/system/offers/comment-create', 'commentCreate', 'offers.edit'],
    ['POST', '/system/offers/load-block-group', 'loadBlockGroup', 'offers.edit'],
    ['GET', '/system/offers/load-block', 'loadBlock', 'offers.edit'],
    ['POST', '/system/offers/load-block', 'loadBlock', 'offers.edit'],
    ['GET', '/system/offers/ensure-default-blocks', 'ensureDefaultBlocks', 'offers.edit'],
    ['GET', '/system/offers/remove-block', 'removeBlock', 'offers.edit'],
    ['POST', '/system/offers/clear-blocks', 'clearBlocks', 'offers.edit'],
    ['GET', '/system/offers/renumber-blocks', 'renumberBlocks', 'offers.edit'],
    ['POST', '/system/offers/renumber-blocks', 'renumberBlocks', 'offers.edit'],
    ['GET', '/system/offers/move-block', 'moveBlock', 'offers.edit'],
    ['POST', '/system/offers/move-block', 'moveBlock', 'offers.edit'],
    ['POST', '/system/offers/load-block-template', 'loadBlockTemplate', 'offers.edit'],
    ['GET', '/system/offers/source-mail-attach', 'sourceMailAttach', 'offers.edit'],
    ['GET', '/system/offers/pdf-download', 'pdfDownload', 'offers.view'],
    ['GET', '/system/offers/pdf-archive-download', 'pdfArchiveDownload', 'offers.view'],
    ['POST', '/system/offers/price-requests/create-save', 'priceRequestCreateSave', 'offers.edit'],
    ['GET', '/system/offers/price-requests/customer-master-address', 'priceRequestCustomerMasterAddress', 'offers.view'],
    ['POST', '/system/offers/price-requests/update', 'priceRequestUpdate', 'offers.edit'],
    ['POST', '/system/offers/price-requests/respond', 'priceRequestRespond', 'offers.edit'],
    ['POST', '/system/offers/price-requests/delete', 'priceRequestDelete', 'offers.edit'],
    ['POST', '/system/offers/price-requests/apply-to-spot-block', 'priceRequestApplyToSpotBlock', 'offers.edit'],
];
foreach ($offerRouteExpectations as [$method, $path, $handler, $access]) {
    $definition = $routes[$method][$path] ?? null;
    if (!is_array($definition)) { $fail($method.' '.$path.' must be declaratively registered'); }
    $expectedController=OfferController::class;
    $migrated=[
        '/system/offers/pdf-download'=>[\App\Http\Controller\TenantOfferPdfController::class,'download','offers.view'],
        '/system/offers/send-mail'=>[\App\Http\Controller\TenantOfferOperationController::class,'mail','offers.mail'],
        '/system/offers/send-link-mail'=>[\App\Http\Controller\TenantOfferPublicLinkController::class,'index','offers.mail'],
        '/system/offers/approval/request'=>[\App\Http\Controller\TenantOfferOperationController::class,'request','offers.edit'],
        '/system/offers/approval/approve'=>[\App\Http\Controller\TenantOfferOperationController::class,'approve','offers.edit'],
        '/system/offers/approval/reject'=>[\App\Http\Controller\TenantOfferOperationController::class,'reject','offers.edit'],
        '/system/offers/pdf-archive-download'=>[\App\Http\Controller\TenantOfferArchiveController::class,'download','offers.view'],
        '/system/offers/duplicate'=>[\App\Http\Controller\TenantOfferCloneController::class,'duplicate','offers.edit'],
        '/system/offers/create-version'=>[\App\Http\Controller\TenantOfferCloneController::class,'version','offers.edit'],
        '/system/offers/customer-search'=>[\App\Http\Controller\TenantOfferLookupController::class,'customers','offers.edit'],
        '/system/offers/contact-search'=>[\App\Http\Controller\TenantOfferLookupController::class,'contacts','offers.edit'],
        '/system/offers/address-search'=>[\App\Http\Controller\TenantOfferLookupController::class,'addresses','offers.edit'],
        '/system/offers/status-update'=>[\App\Http\Controller\TenantOfferStatusController::class,'update',Router::LOGIN],
        '/system/offers/hide'=>[\App\Http\Controller\TenantOfferTrashController::class,'hide',Router::LOGIN],
        '/system/offers/restore'=>[\App\Http\Controller\TenantOfferTrashController::class,'restore',Router::LOGIN],
        '/system/offers/comment-create'=>[\App\Http\Controller\TenantOfferCommentController::class,'create',Router::LOGIN],
    ];
    if(isset($migrated[$path]))[$expectedController,$handler,$access]=$migrated[$path];
    if (($definition['handler'] ?? null) !== [$expectedController, $handler]) {
        $fail($method.' '.$path.' must use OfferController::'.$handler);
    }
    if (($definition['access'] ?? null) !== $access) {
        $fail($method.' '.$path.' must require '.$access);
    }
}

foreach ([
    ['/system/offers/send-link-mail/deliver', 'deliver'],
    ['/system/offers/send-link-mail/reconcile', 'reconcile'],
] as [$path, $handler]) {
    $definition=$routes['POST'][$path]??null;
    if(!is_array($definition)||($definition['handler']??null)!==[\App\Http\Controller\TenantOfferPublicLinkController::class,$handler]||($definition['access']??null)!=='offers.mail'||($definition['tenantReady']??false)!==true)$fail('POST '.$path.' must be a tenant-ready offers.mail route');
}

$offerSettingsRouteExpectations = [
    '/system/offers/contacts' => [ContactSettingsController::class, 'index', 'offers.blocks'],
    '/system/offers/freight' => [OfferSettingsController::class, 'freight', 'offers.edit'],
    '/system/settings/offer-numbering' => [OfferSettingsController::class, 'numbering', 'offers.templates'],
    '/system/offers/settings' => [OfferSettingsController::class, 'numbering', 'offers.templates'],
    '/system/settings/block-groups' => [OfferSettingsController::class, 'blockGroups', 'offers.blocks'],
    '/system/offers/block-groups' => [OfferSettingsController::class, 'blockGroups', 'offers.blocks'],
    '/system/settings/services' => [OfferSettingsController::class, 'services', 'offers.services'],
    '/system/offers/services' => [OfferSettingsController::class, 'legacyServices', 'offers.services'],
    '/system/settings/blocks' => [OfferSettingsController::class, 'blocks', 'offers.blocks'],
    '/system/offers/blocks' => [OfferSettingsController::class, 'blocks', 'offers.blocks'],
    '/system/offers/svs-insurance' => [OfferSettingsController::class, 'svsInsurance', 'offers.blocks'],
    '/system/settings/fuel-surcharges' => [OfferSettingsController::class, 'surcharges', 'offers.blocks'],
    '/system/offers/surcharges' => [OfferSettingsController::class, 'surcharges', 'offers.blocks'],
    '/system/settings/tariff-countries' => [OfferSettingsController::class, 'tariffCountries', 'offers.tariffs'],
    '/system/offers/tariff-countries' => [OfferSettingsController::class, 'tariffCountries', 'offers.tariffs'],
    '/system/settings/tariff-matrix' => [OfferSettingsController::class, 'offerScopedFreightNotice', 'offers.tariffs'],
    '/system/offers/tariff-matrix' => [OfferSettingsController::class, 'offerScopedFreightNotice', 'offers.tariffs'],
    '/system/settings/matrix-admin' => [OfferSettingsController::class, 'offerScopedFreightNotice', 'offers.tariffs'],
    '/system/offers/matrix-admin' => [OfferSettingsController::class, 'offerScopedFreightNotice', 'offers.tariffs'],
];
// Nutzerentscheidung 26.11.2026: globale Preiswartung entfernt.
foreach (['/system/settings/price-adjustments','/system/offers/price-adjustments'] as $removedPath) {
    foreach (['GET','POST'] as $removedMethod) if (isset($routes[$removedMethod][$removedPath])) throw new RuntimeException('Removed price maintenance route still registered: '.$removedMethod.' '.$removedPath);
}
foreach ($offerSettingsRouteExpectations as $path => [$controller, $handler, $access]) {
    foreach (['GET', 'POST'] as $method) {
        $definition = $routes[$method][$path] ?? null;
        if (!is_array($definition)) { $fail($method.' '.$path.' must be declaratively registered'); }
        if (($definition['handler'] ?? null) !== [$controller, $handler]) {
            $fail($method.' '.$path.' must use '.$controller.'::'.$handler);
        }
        if (($definition['access'] ?? null) !== $access) {
            $fail($method.' '.$path.' must require '.$access);
        }
    }
}

foreach (['GET', 'POST'] as $method) {
    $offerCreate = $routes[$method]['/system/offers/create'] ?? null;
    if (!is_array($offerCreate)) { $fail($method.' /system/offers/create must be declaratively registered'); }
    if (($offerCreate['handler'] ?? null) !== [\App\Http\Controller\TenantOfferFormController::class, 'create']) {
        $fail($method.' /system/offers/create must use OfferController::create');
    }
    if (($offerCreate['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /system/offers/create must require offers.edit');
    }

    $offerEdit = $routes[$method]['/system/offers/edit'] ?? null;
    if (!is_array($offerEdit)) { $fail($method.' /system/offers/edit must be declaratively registered'); }
    if (($offerEdit['handler'] ?? null) !== [\App\Http\Controller\TenantOfferFormController::class, 'edit']) {
        $fail($method.' /system/offers/edit must use OfferController::edit');
    }
    if (($offerEdit['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /system/offers/edit must require offers.edit');
    }

    $offerBlockEdit = $routes[$method]['/system/offers/block-edit'] ?? null;
    if (!is_array($offerBlockEdit)) { $fail($method.' /system/offers/block-edit must be declaratively registered'); }
    if (($offerBlockEdit['handler'] ?? null) !== [OfferController::class, 'blockEdit']) {
        $fail($method.' /system/offers/block-edit must use OfferController::blockEdit');
    }
    if (($offerBlockEdit['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /system/offers/block-edit must require offers.edit');
    }
}

foreach (['GET', 'POST'] as $method) {
    $publicOffer = $routes[$method]['/angebot'] ?? null;
    if (!is_array($publicOffer)) { $fail($method.' /angebot must be declaratively registered'); }
    if (($publicOffer['handler'] ?? null) !== [\App\Http\Controller\OfferPortalController::class, 'index']) {
        $fail($method.' /angebot must use OfferPortalController::index');
    }
    if (($publicOffer['access'] ?? null) !== Router::PUBLIC) {
        $fail($method.' /angebot must remain explicitly public');
    }
}

foreach (['GET', 'POST'] as $method) {
    $sendInternalMail = $routes[$method]['/system/offers/send-internal-mail'] ?? null;
    if (!is_array($sendInternalMail)) { $fail($method.' /system/offers/send-internal-mail must be declaratively registered'); }
    if (($sendInternalMail['handler'] ?? null) !== [\App\Http\Controller\TenantOfferInternalDeliveryController::class, 'index']) {
        $fail($method.' /system/offers/send-internal-mail must use TenantOfferInternalDeliveryController::index');
    }
    if (($sendInternalMail['access'] ?? null) !== 'offers.mail') {
        $fail($method.' /system/offers/send-internal-mail must require offers.mail');
    }
    if (($sendInternalMail['tenantReady'] ?? false) !== true) { $fail($method.' /system/offers/send-internal-mail must be tenant ready'); }
}
$internalReconcile=$routes['POST']['/system/offers/send-internal-mail/reconcile']??null;
if(!is_array($internalReconcile)||($internalReconcile['handler']??null)!==[\App\Http\Controller\TenantOfferInternalDeliveryController::class,'reconcile']||($internalReconcile['access']??null)!=='offers.mail'||($internalReconcile['tenantReady']??false)!==true)$fail('Internal offer reconciliation route must be declarative and tenant ready');

$offerTrash = $routes['GET']['/system/offers/trash'] ?? null;
if (!is_array($offerTrash)) { $fail('GET /system/offers/trash must be declaratively registered'); }
if (($offerTrash['handler'] ?? null) !== [\App\Http\Controller\TenantOfferTrashController::class, 'index']) {
    $fail('GET /system/offers/trash must use TenantOfferTrashController::index');
}
if (($offerTrash['access'] ?? null) !== 'offers.view') {
    $fail('GET /system/offers/trash must require offers.view');
}

$offerShow = $routes['GET']['/system/offers/show'] ?? null;
if (!is_array($offerShow)) { $fail('GET /system/offers/show must be declaratively registered'); }
if (($offerShow['handler'] ?? null) !== [\App\Http\Controller\OfferReadController::class, 'show']) {
    $fail('GET /system/offers/show must use OfferController::show');
}
if (($offerShow['access'] ?? null) !== Router::LOGIN) {
    $fail('GET /system/offers/show must require offers.view');
}

$offerApproval = $routes['GET']['/system/offers/approval'] ?? null;
if (!is_array($offerApproval)) { $fail('GET /system/offers/approval must be declaratively registered'); }
if (($offerApproval['handler'] ?? null) !== [\App\Http\Controller\TenantOfferOperationController::class, 'approval']) {
    $fail('GET /system/offers/approval must use OfferController::approval');
}
if (($offerApproval['access'] ?? null) !== 'offers.edit') {
    $fail('GET /system/offers/approval must require offers.edit');
}

$offerPdf = $routes['GET']['/system/offers/pdf'] ?? null;
if (!is_array($offerPdf)) { $fail('GET /system/offers/pdf must be declaratively registered'); }
if (($offerPdf['handler'] ?? null) !== [\App\Http\Controller\TenantOfferPdfController::class, 'open']) {
    $fail('GET /system/offers/pdf must use OfferController::pdf');
}
if (($offerPdf['access'] ?? null) !== 'offers.view') {
    $fail('GET /system/offers/pdf must require offers.view');
}

$pdfArchives = $routes['GET']['/system/offers/pdf-archives'] ?? null;
if (!is_array($pdfArchives)) { $fail('GET /system/offers/pdf-archives must be declaratively registered'); }
if (($pdfArchives['handler'] ?? null) !== [\App\Http\Controller\TenantOfferArchiveController::class, 'index']) {
    $fail('GET /system/offers/pdf-archives must use TenantOfferArchiveController::index');
}
if (($pdfArchives['access'] ?? null) !== 'offers.view') {
    $fail('GET /system/offers/pdf-archives must require offers.view');
}

$downloadLog = $routes['GET']['/system/offers/download-log'] ?? null;
if (!is_array($downloadLog)) { $fail('GET /system/offers/download-log must be declaratively registered'); }
if (($downloadLog['handler'] ?? null) !== [\App\Http\Controller\TenantOfferDownloadLogController::class, 'index']
    || ($downloadLog['tenantReady'] ?? false) !== true) {
    $fail('GET /system/offers/download-log must use TenantOfferDownloadLogController::index');
}
if (($downloadLog['access'] ?? null) !== 'offers.view') {
    $fail('GET /system/offers/download-log must require offers.view');
}

foreach (['GET', 'POST'] as $method) {
    $cooperationCreate = $routes[$method]['/system/offers/cooperation-create'] ?? null;
    if (!is_array($cooperationCreate)) { $fail($method.' /system/offers/cooperation-create must be declaratively registered'); }
    if (($cooperationCreate['handler'] ?? null) !== [\App\Http\Controller\TenantOfferCooperationCreateController::class, 'create']
        || ($cooperationCreate['tenantReady'] ?? false) !== true) {
        $fail($method.' /system/offers/cooperation-create must use the tenant controller');
    }
    if (($cooperationCreate['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /system/offers/cooperation-create must require offers.edit');
    }
}
foreach ([
    ['GET','/system/offers/cooperation-pdf',\App\Http\Controller\TenantOfferCooperationPdfController::class,'open','offers.view'],
    ['POST','/system/offers/cooperation-delete',\App\Http\Controller\TenantOfferCooperationController::class,'delete','offers.edit'],
    ['GET','/system/offers/cooperations',\App\Http\Controller\TenantOfferCooperationController::class,'index','offers.view'],
] as [$method,$path,$class,$action,$permission]) {
    $route=$routes[$method][$path]??null;
    if(!is_array($route)||($route['handler']??null)!==[$class,$action]
        ||($route['access']??null)!==$permission||($route['tenantReady']??false)!==true) {
        $fail($method.' '.$path.' lost tenant handler, access or boundary release');
    }
}

$priceRequests = $routes['GET']['/system/offers/price-requests'] ?? null;
if (!is_array($priceRequests)) { $fail('GET /system/offers/price-requests must be declaratively registered'); }
if (($priceRequests['handler'] ?? null) !== [OfferController::class, 'priceRequests']) {
    $fail('GET /system/offers/price-requests must use OfferController::priceRequests');
}
if (($priceRequests['access'] ?? null) !== 'offers.view') {
    $fail('GET /system/offers/price-requests must require offers.view');
}

$priceRequestCreate = $routes['GET']['/system/offers/price-requests/create'] ?? null;
if (!is_array($priceRequestCreate)) { $fail('GET /system/offers/price-requests/create must be declaratively registered'); }
if (($priceRequestCreate['handler'] ?? null) !== [OfferController::class, 'priceRequestCreate']) {
    $fail('GET /system/offers/price-requests/create must use OfferController::priceRequestCreate');
}
if (($priceRequestCreate['access'] ?? null) !== 'offers.edit') {
    $fail('GET /system/offers/price-requests/create must require offers.edit');
}

$publicRouter = new Router();
$publicRouter->get('/health', static fn (): string => 'ok', Router::PUBLIC);
ob_start();
$handled = $publicRouter->dispatch('GET', '/health');
$output = (string)ob_get_clean();
if (!$handled || $output !== 'ok') { $fail('explicit public routes must remain dispatchable'); }

fwrite(STDOUT, 'router declarative permission tests passed ('.$count." routes)\n");
