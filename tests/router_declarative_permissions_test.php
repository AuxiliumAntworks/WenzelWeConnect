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
    $router->get('/admin/test-without-access', static fn (): string => 'unsafe');
    $fail('new routes without an explicit access declaration must be impossible');
} catch (ArgumentCountError) {
    // Erwartet: Access ist ein Pflichtargument.
}

$reflection = new ReflectionClass($router);
$routesProperty = $reflection->getProperty('routes');
$routes = $routesProperty->getValue($router);
$count = 0;
$publicAdminRoutes = [
    '/admin/login/microsoft/start',
    '/admin/login/microsoft/callback',
    '/admin/login/invite',
    '/admin/2fa',
    '/admin/device-pairing',
];
foreach ($routes as $method => $methodRoutes) {
    foreach ($methodRoutes as $path => $definition) {
        $count++;
        $access = $definition['access'] ?? null;
        if ($access === null || $access === '' || $access === []) {
            $fail($method.' '.$path.' has no access declaration');
        }
        $requirements = is_array($access) ? $access : [$access];
        if (str_starts_with($path, '/admin/')
            && in_array(Router::PUBLIC, $requirements, true)
            && !in_array($path, $publicAdminRoutes, true)) {
            $fail($method.' '.$path.' must not be declared public');
        }
    }
}
if ($count < 100) { $fail('unexpectedly few declarative routes were loaded'); }

foreach (['/', '/admin'] as $dashboardPath) {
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
    $projectColors = $routes[$method]['/admin/settings/project-colors'] ?? null;
    if (!is_array($projectColors)) { $fail($method.' /admin/settings/project-colors must be declaratively registered'); }
    if (($projectColors['handler'] ?? null) !== [DesignSettingsController::class, 'projectColors']) {
        $fail($method.' /admin/settings/project-colors must use DesignSettingsController::projectColors');
    }
    if (($projectColors['access'] ?? null) !== 'offers.templates') {
        $fail($method.' /admin/settings/project-colors must require offers.templates');
    }
}

$communicationRoutes = [
    ['/admin/settings/customer-portal', CommunicationSettingsController::class, 'customerPortal', 'offers.templates'],
    ['/admin/settings/contact-data-completion', CommunicationSettingsController::class, 'contactDataCompletion', Router::SUPERADMIN],
    ['/admin/settings/mail-templates', MailTemplateSettingsController::class, 'index', 'settings.mail'],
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
    $path = '/admin/settings/contact-data-completion/'.$suffix;
    $route = $routes['POST'][$path] ?? null;
    if (!is_array($route) || ($route['handler'] ?? null) !== [CommunicationSettingsController::class, $action] || ($route['access'] ?? null) !== Router::SUPERADMIN) {
        $fail('POST '.$path.' must use the superadmin communication controller');
    }
}

foreach (['GET', 'POST'] as $method) {
    $companyContact = $routes[$method]['/admin/settings/company-contact'] ?? null;
    if (!is_array($companyContact)) { $fail($method.' /admin/settings/company-contact must be declaratively registered'); }
    if (($companyContact['handler'] ?? null) !== [CompanyContactSettingsController::class, 'index']) {
        $fail($method.' /admin/settings/company-contact must use CompanyContactSettingsController::index');
    }
    if (($companyContact['access'] ?? null) !== 'offers.templates') {
        $fail($method.' /admin/settings/company-contact must require offers.templates');
    }

    $contacts = $routes[$method]['/admin/settings/contacts'] ?? null;
    if (!is_array($contacts)) { $fail($method.' /admin/settings/contacts must be declaratively registered'); }
    if (($contacts['handler'] ?? null) !== [ContactSettingsController::class, 'index']) {
        $fail($method.' /admin/settings/contacts must use ContactSettingsController::index');
    }
    if (($contacts['access'] ?? null) !== 'offers.blocks') {
        $fail($method.' /admin/settings/contacts must require offers.blocks');
    }
}

foreach (['GET', 'POST'] as $method) {
    $mailSettings = $routes[$method]['/admin/settings/mail'] ?? null;
    if (!is_array($mailSettings)) { $fail($method.' /admin/settings/mail must be declaratively registered'); }
    if (($mailSettings['handler'] ?? null) !== [MailSettingsController::class, 'index']) {
        $fail($method.' /admin/settings/mail must use MailSettingsController::index');
    }
    if (($mailSettings['access'] ?? null) !== 'settings.mail') {
        $fail($method.' /admin/settings/mail must require settings.mail');
    }
}

$offerRouteExpectations = [
    ['GET', '/admin/offers/documents', 'documents', 'offers.view'],
    ['GET', '/admin/offers/lead-document-download', 'leadDocumentDownload', 'offers.view'],
    ['GET', '/admin/offers/send-mail', 'sendMail', 'offers.mail'],
    ['POST', '/admin/offers/send-mail', 'sendMail', 'offers.mail'],
    ['GET', '/admin/offers/send-link-mail', 'sendLinkMail', 'offers.mail'],
    ['POST', '/admin/offers/send-link-mail', 'sendLinkMail', 'offers.mail'],
    ['GET', '/admin/offers/price-requests/edit', 'priceRequestEdit', 'offers.edit'],
    ['GET', '/admin/offers/price-requests/show', 'priceRequestShow', 'offers.view'],
    ['GET', '/admin/offers/price-requests/reject', 'priceRequestReject', 'offers.edit'],
    ['POST', '/admin/offers/price-requests/reject', 'priceRequestReject', 'offers.edit'],
    ['GET', '/admin/offers/price-requests/search-for-spot', 'priceRequestSearchForSpot', 'offers.edit'],
    ['GET', '/admin/offers/freight-pdf-check', 'freightPdfCheck', 'offers.view'],
    ['POST', '/admin/offers/freight-pdf-check', 'freightPdfCheck', 'offers.view'],
    ['GET', '/admin/offers/load-block-check', 'loadBlockCheck', 'offers.edit'],
    ['GET', '/admin/offers/customer-search', 'customerSearch', 'offers.edit'],
    ['GET', '/admin/offers/contact-search', 'contactSearch', 'offers.edit'],
    ['GET', '/admin/offers/address-search', 'addressSearch', 'offers.edit'],
    ['POST', '/admin/offers/status-update', 'statusUpdate', 'offers.edit'],
    ['POST', '/admin/offers/approval/request', 'approvalRequest', 'offers.edit'],
    ['POST', '/admin/offers/approval/approve', 'approvalApprove', 'offers.edit'],
    ['POST', '/admin/offers/approval/reject', 'approvalReject', 'offers.edit'],
    ['GET', '/admin/offers/duplicate', 'duplicate', 'offers.edit'],
    ['POST', '/admin/offers/duplicate', 'duplicate', 'offers.edit'],
    ['GET', '/admin/offers/create-version', 'createVersion', 'offers.edit'],
    ['POST', '/admin/offers/create-version', 'createVersion', 'offers.edit'],
    ['POST', '/admin/offers/hide', 'hide', 'offers.view'],
    ['POST', '/admin/offers/restore', 'restore', 'offers.view'],
    ['POST', '/admin/offers/comment-create', 'commentCreate', 'offers.edit'],
    ['POST', '/admin/offers/note-create', 'noteCreate', 'offers.edit'],
    ['POST', '/admin/offers/load-block-group', 'loadBlockGroup', 'offers.edit'],
    ['GET', '/admin/offers/load-block', 'loadBlock', 'offers.edit'],
    ['POST', '/admin/offers/load-block', 'loadBlock', 'offers.edit'],
    ['GET', '/admin/offers/ensure-default-blocks', 'ensureDefaultBlocks', 'offers.edit'],
    ['GET', '/admin/offers/remove-block', 'removeBlock', 'offers.edit'],
    ['POST', '/admin/offers/clear-blocks', 'clearBlocks', 'offers.edit'],
    ['GET', '/admin/offers/renumber-blocks', 'renumberBlocks', 'offers.edit'],
    ['POST', '/admin/offers/renumber-blocks', 'renumberBlocks', 'offers.edit'],
    ['GET', '/admin/offers/move-block', 'moveBlock', 'offers.edit'],
    ['POST', '/admin/offers/move-block', 'moveBlock', 'offers.edit'],
    ['POST', '/admin/offers/load-block-template', 'loadBlockTemplate', 'offers.edit'],
    ['GET', '/admin/offers/source-mail-attach', 'sourceMailAttach', 'offers.edit'],
    ['GET', '/admin/offers/source-mail-download', 'sourceMailDownload', 'offers.view'],
    ['GET', '/admin/offers/pdf-download', 'pdfDownload', 'offers.view'],
    ['GET', '/admin/offers/pdf-archive-download', 'pdfArchiveDownload', 'offers.view'],
    ['POST', '/admin/offers/price-requests/create-save', 'priceRequestCreateSave', 'offers.edit'],
    ['GET', '/admin/offers/price-requests/customer-master-address', 'priceRequestCustomerMasterAddress', 'offers.view'],
    ['POST', '/admin/offers/price-requests/update', 'priceRequestUpdate', 'offers.edit'],
    ['POST', '/admin/offers/price-requests/respond', 'priceRequestRespond', 'offers.edit'],
    ['POST', '/admin/offers/price-requests/delete', 'priceRequestDelete', 'offers.edit'],
    ['POST', '/admin/offers/price-requests/apply-to-spot-block', 'priceRequestApplyToSpotBlock', 'offers.edit'],
];
foreach ($offerRouteExpectations as [$method, $path, $handler, $access]) {
    $definition = $routes[$method][$path] ?? null;
    if (!is_array($definition)) { $fail($method.' '.$path.' must be declaratively registered'); }
    $expectedController=OfferController::class;
    $migrated=[
        '/admin/offers/pdf-archive-download'=>[\App\Http\Controller\TenantOfferArchiveController::class,'download','offers.view'],
        '/admin/offers/duplicate'=>[\App\Http\Controller\TenantOfferCloneController::class,'duplicate','offers.edit'],
        '/admin/offers/create-version'=>[\App\Http\Controller\TenantOfferCloneController::class,'version','offers.edit'],
        '/admin/offers/customer-search'=>[\App\Http\Controller\TenantOfferLookupController::class,'customers','offers.edit'],
        '/admin/offers/contact-search'=>[\App\Http\Controller\TenantOfferLookupController::class,'contacts','offers.edit'],
        '/admin/offers/address-search'=>[\App\Http\Controller\TenantOfferLookupController::class,'addresses','offers.edit'],
        '/admin/offers/status-update'=>[\App\Http\Controller\TenantOfferStatusController::class,'update',Router::LOGIN],
        '/admin/offers/hide'=>[\App\Http\Controller\TenantOfferTrashController::class,'hide',Router::LOGIN],
        '/admin/offers/restore'=>[\App\Http\Controller\TenantOfferTrashController::class,'restore',Router::LOGIN],
        '/admin/offers/comment-create'=>[\App\Http\Controller\TenantOfferCommentController::class,'create',Router::LOGIN],
    ];
    if(isset($migrated[$path]))[$expectedController,$handler,$access]=$migrated[$path];
    if (($definition['handler'] ?? null) !== [$expectedController, $handler]) {
        $fail($method.' '.$path.' must use OfferController::'.$handler);
    }
    if (($definition['access'] ?? null) !== $access) {
        $fail($method.' '.$path.' must require '.$access);
    }
}

$offerSettingsRouteExpectations = [
    '/admin/offers/contacts' => [ContactSettingsController::class, 'index', 'offers.blocks'],
    '/admin/offers/freight' => [OfferSettingsController::class, 'freight', 'offers.edit'],
    '/admin/settings/offer-numbering' => [OfferSettingsController::class, 'numbering', 'offers.templates'],
    '/admin/offers/settings' => [OfferSettingsController::class, 'numbering', 'offers.templates'],
    '/admin/settings/block-groups' => [OfferSettingsController::class, 'blockGroups', 'offers.blocks'],
    '/admin/offers/block-groups' => [OfferSettingsController::class, 'blockGroups', 'offers.blocks'],
    '/admin/settings/services' => [OfferSettingsController::class, 'services', 'offers.services'],
    '/admin/offers/services' => [OfferSettingsController::class, 'legacyServices', 'offers.services'],
    '/admin/settings/blocks' => [OfferSettingsController::class, 'blocks', 'offers.blocks'],
    '/admin/offers/blocks' => [OfferSettingsController::class, 'blocks', 'offers.blocks'],
    '/admin/offers/svs-insurance' => [OfferSettingsController::class, 'svsInsurance', 'offers.blocks'],
    '/admin/settings/fuel-surcharges' => [OfferSettingsController::class, 'surcharges', 'offers.blocks'],
    '/admin/offers/surcharges' => [OfferSettingsController::class, 'surcharges', 'offers.blocks'],
    '/admin/settings/tariff-countries' => [OfferSettingsController::class, 'tariffCountries', 'offers.tariffs'],
    '/admin/offers/tariff-countries' => [OfferSettingsController::class, 'tariffCountries', 'offers.tariffs'],
    '/admin/settings/tariff-matrix' => [OfferSettingsController::class, 'offerScopedFreightNotice', 'offers.tariffs'],
    '/admin/offers/tariff-matrix' => [OfferSettingsController::class, 'offerScopedFreightNotice', 'offers.tariffs'],
    '/admin/settings/matrix-admin' => [OfferSettingsController::class, 'offerScopedFreightNotice', 'offers.tariffs'],
    '/admin/offers/matrix-admin' => [OfferSettingsController::class, 'offerScopedFreightNotice', 'offers.tariffs'],
    '/admin/settings/price-adjustments' => [OfferSettingsController::class, 'priceAdjustments', 'offers.price_adjustments'],
    '/admin/offers/price-adjustments' => [OfferSettingsController::class, 'priceAdjustments', 'offers.price_adjustments'],
];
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
    $offerCreate = $routes[$method]['/admin/offers/create'] ?? null;
    if (!is_array($offerCreate)) { $fail($method.' /admin/offers/create must be declaratively registered'); }
    if (($offerCreate['handler'] ?? null) !== [\App\Http\Controller\TenantOfferFormController::class, 'create']) {
        $fail($method.' /admin/offers/create must use OfferController::create');
    }
    if (($offerCreate['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /admin/offers/create must require offers.edit');
    }

    $offerEdit = $routes[$method]['/admin/offers/edit'] ?? null;
    if (!is_array($offerEdit)) { $fail($method.' /admin/offers/edit must be declaratively registered'); }
    if (($offerEdit['handler'] ?? null) !== [\App\Http\Controller\TenantOfferFormController::class, 'edit']) {
        $fail($method.' /admin/offers/edit must use OfferController::edit');
    }
    if (($offerEdit['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /admin/offers/edit must require offers.edit');
    }

    $offerBlockEdit = $routes[$method]['/admin/offers/block-edit'] ?? null;
    if (!is_array($offerBlockEdit)) { $fail($method.' /admin/offers/block-edit must be declaratively registered'); }
    if (($offerBlockEdit['handler'] ?? null) !== [OfferController::class, 'blockEdit']) {
        $fail($method.' /admin/offers/block-edit must use OfferController::blockEdit');
    }
    if (($offerBlockEdit['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /admin/offers/block-edit must require offers.edit');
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
    $sendInternalMail = $routes[$method]['/admin/offers/send-internal-mail'] ?? null;
    if (!is_array($sendInternalMail)) { $fail($method.' /admin/offers/send-internal-mail must be declaratively registered'); }
    if (($sendInternalMail['handler'] ?? null) !== [OfferController::class, 'sendInternalMail']) {
        $fail($method.' /admin/offers/send-internal-mail must use OfferController::sendInternalMail');
    }
    if (($sendInternalMail['access'] ?? null) !== 'offers.mail') {
        $fail($method.' /admin/offers/send-internal-mail must require offers.mail');
    }
}

$offerTrash = $routes['GET']['/admin/offers/trash'] ?? null;
if (!is_array($offerTrash)) { $fail('GET /admin/offers/trash must be declaratively registered'); }
if (($offerTrash['handler'] ?? null) !== [\App\Http\Controller\TenantOfferTrashController::class, 'index']) {
    $fail('GET /admin/offers/trash must use OfferController::trash');
}
if (($offerTrash['access'] ?? null) !== Router::LOGIN) {
    $fail('GET /admin/offers/trash must require offers.view');
}

$offerShow = $routes['GET']['/admin/offers/show'] ?? null;
if (!is_array($offerShow)) { $fail('GET /admin/offers/show must be declaratively registered'); }
if (($offerShow['handler'] ?? null) !== [\App\Http\Controller\OfferReadController::class, 'show']) {
    $fail('GET /admin/offers/show must use OfferController::show');
}
if (($offerShow['access'] ?? null) !== Router::LOGIN) {
    $fail('GET /admin/offers/show must require offers.view');
}

$offerApproval = $routes['GET']['/admin/offers/approval'] ?? null;
if (!is_array($offerApproval)) { $fail('GET /admin/offers/approval must be declaratively registered'); }
if (($offerApproval['handler'] ?? null) !== [OfferController::class, 'approval']) {
    $fail('GET /admin/offers/approval must use OfferController::approval');
}
if (($offerApproval['access'] ?? null) !== 'offers.edit') {
    $fail('GET /admin/offers/approval must require offers.edit');
}

$offerPdf = $routes['GET']['/admin/offers/pdf'] ?? null;
if (!is_array($offerPdf)) { $fail('GET /admin/offers/pdf must be declaratively registered'); }
if (($offerPdf['handler'] ?? null) !== [OfferController::class, 'pdf']) {
    $fail('GET /admin/offers/pdf must use OfferController::pdf');
}
if (($offerPdf['access'] ?? null) !== 'offers.view') {
    $fail('GET /admin/offers/pdf must require offers.view');
}

$pdfArchives = $routes['GET']['/admin/offers/pdf-archives'] ?? null;
if (!is_array($pdfArchives)) { $fail('GET /admin/offers/pdf-archives must be declaratively registered'); }
if (($pdfArchives['handler'] ?? null) !== [\App\Http\Controller\TenantOfferArchiveController::class, 'index']) {
    $fail('GET /admin/offers/pdf-archives must use TenantOfferArchiveController::index');
}
if (($pdfArchives['access'] ?? null) !== 'offers.view') {
    $fail('GET /admin/offers/pdf-archives must require offers.view');
}

$downloadLog = $routes['GET']['/admin/offers/download-log'] ?? null;
if (!is_array($downloadLog)) { $fail('GET /admin/offers/download-log must be declaratively registered'); }
if (($downloadLog['handler'] ?? null) !== [OfferController::class, 'downloadLog']) {
    $fail('GET /admin/offers/download-log must use OfferController::downloadLog');
}
if (($downloadLog['access'] ?? null) !== 'offers.view') {
    $fail('GET /admin/offers/download-log must require offers.view');
}

foreach (['GET', 'POST'] as $method) {
    $cooperationCreate = $routes[$method]['/admin/offers/cooperation-create'] ?? null;
    if (!is_array($cooperationCreate)) { $fail($method.' /admin/offers/cooperation-create must be declaratively registered'); }
    if (($cooperationCreate['handler'] ?? null) !== [OfferController::class, 'cooperationCreate']) {
        $fail($method.' /admin/offers/cooperation-create must use OfferController::cooperationCreate');
    }
    if (($cooperationCreate['access'] ?? null) !== 'offers.edit') {
        $fail($method.' /admin/offers/cooperation-create must require offers.edit');
    }
}

$priceRequests = $routes['GET']['/admin/offers/price-requests'] ?? null;
if (!is_array($priceRequests)) { $fail('GET /admin/offers/price-requests must be declaratively registered'); }
if (($priceRequests['handler'] ?? null) !== [OfferController::class, 'priceRequests']) {
    $fail('GET /admin/offers/price-requests must use OfferController::priceRequests');
}
if (($priceRequests['access'] ?? null) !== 'offers.view') {
    $fail('GET /admin/offers/price-requests must require offers.view');
}

$priceRequestCreate = $routes['GET']['/admin/offers/price-requests/create'] ?? null;
if (!is_array($priceRequestCreate)) { $fail('GET /admin/offers/price-requests/create must be declaratively registered'); }
if (($priceRequestCreate['handler'] ?? null) !== [OfferController::class, 'priceRequestCreate']) {
    $fail('GET /admin/offers/price-requests/create must use OfferController::priceRequestCreate');
}
if (($priceRequestCreate['access'] ?? null) !== 'offers.edit') {
    $fail('GET /admin/offers/price-requests/create must require offers.edit');
}

$publicRouter = new Router();
$publicRouter->get('/health', static fn (): string => 'ok', Router::PUBLIC);
ob_start();
$handled = $publicRouter->dispatch('GET', '/health');
$output = (string)ob_get_clean();
if (!$handled || $output !== 'ok') { $fail('explicit public routes must remain dispatchable'); }

fwrite(STDOUT, 'router declarative permission tests passed ('.$count." routes)\n");
