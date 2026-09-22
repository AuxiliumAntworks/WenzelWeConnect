<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/CustomerController.php');
$service = file_get_contents($root . '/app/Services/CustomerShowService.php');
$sections = file_get_contents($root . '/app/Services/CustomerDetailSections.php');
$view = file_get_contents($root . '/app/Views/customers/show.php');
$adminCss = file_get_contents($root . '/public/assets/admin/admin-pro.css');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($routes, "\$router->get('/system/customers/show', [CustomerController::class, 'show'], 'customers.view');"), 'Deklarative Kundendetailroute fehlt.');
$assert(str_contains($controller, '(new CustomerShowService())->pageData('), 'CustomerController verwendet den Detailservice nicht.');
$assert(str_contains($controller, "Auth::requirePermission('customers.view')"), 'Berechtigungsprüfung fehlt im Detailservice.');
$assert(str_contains($service, 'CustomerDetailSections($pdo,$offerContext)'), 'Abschnittsprovider fehlt.');
$assert(str_contains($service, 'RouteDistanceService::ensureSchema'), 'Routeninformationen fehlen im Detailservice.');
$assert(str_contains($sections, 'RevenueReportingService::isReady'), 'Umsatzinformationen fehlen im Detailservice.');
$assert(str_contains($controller, "render('customers/show', \$data)"), 'Detailservice rendert die neue View nicht.');
$assert(!str_contains($service, 'customer-tab-panel-offers'), 'Kundendetail-Markup liegt noch im Service.');
$assert(str_contains($view, 'customer-tab-panel-offers'), 'Kundendetail-Markup fehlt in der View.');
$assert(str_contains($sections, 'CustomerDocumentService::ready'), 'Dokumentenmodul wird im Kundendetail nicht schema-sicher geladen.');
$assert(str_contains($sections, 'customer_document_access_log'), 'Downloadanzahl der Kundendokumente fehlt.');
$assert(str_contains($view, "'documents','Dokumente'"), 'Dokumente-Tab fehlt im Kundendetail.');
$assert(str_contains($sections, '(new AddressMapSnapshotService())->forCustomer($pdo, $id)'), 'Gespeicherte Karten fehlen in den vorbereiteten Kundendaten.');
$assert(str_contains($sections, '$customerDocumentCount += count($customerAddressMaps)'), 'Karten fehlen im Dokumentenzähler.');
$assert(str_contains($view, "require __DIR__.'/address-maps.php'"), 'Gespeicherte Karten fehlen im Dokumentenreiter.');

$assert(str_contains($view, 'customer-tab-panel-documents'), 'Dokumente-Panel fehlt im Kundendetail.');
$assert(str_contains($view, '/system/documents/edit?customer_id='), 'Neues Anschreiben übernimmt den Kunden nicht.');
$assert(str_contains($view, "Ui::filePicker('documents[]'"), 'Drag-and-drop-Mehrfachupload fehlt im Dokumente-Tab.');
$assert(str_contains($view, 'name="return_to_customer"'), 'Dokumentupload kehrt nicht in die Kundenakte zurück.');
$assert(str_contains($view, 'use App\\Auth\\Auth;'), 'Auth-Import der Kundendetail-View fehlt.');
$assert(str_contains($view, "\$contactStatus === 'inactive'"), 'Inaktive Ansprechpartner werden in der Kundenakte nicht erkannt.');
$assert(str_contains($view, "' is-inactive'"), 'Inaktiven Ansprechpartnern fehlt die Statusklasse.');
$assert(str_contains($view, '>Inaktiv</span>'), 'Die sichtbare Inaktiv-Kennzeichnung fehlt.');
$assert(str_contains($adminCss, '.wc-customer-contact-overview-row.is-inactive>td{background:var(--wc-color-neutral-surface,#f2f4f7)}'), 'Der hellgraue Hintergrund fuer inaktive Ansprechpartner fehlt.');
$assert(!str_contains($legacy, 'function wenzel_customer_show_page'), 'Legacy-Kundendetailfunktion ist noch vorhanden.');
$assert(!str_contains($legacy, "if (\$path === '/system/customers/show')"), 'Legacy-Kundendetailroute ist noch vorhanden.');

echo "customer show new structure test passed\n";

$assert(str_contains($view, "Auth::user(), 'Unternehmen'"), 'Unternehmensdetails benötigen die fachliche Dachzeile Unternehmen.');
