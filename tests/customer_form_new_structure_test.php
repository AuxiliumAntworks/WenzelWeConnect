<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/CustomerController.php');
$service = file_get_contents($root . '/app/Services/CustomerFormService.php');
$view = file_get_contents($root . '/app/Views/customers/form.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($routes, "\$router->get('/admin/customers/create', [CustomerController::class, 'create'], 'customers.edit');"), 'GET-Route für Kundenanlage fehlt.');
$assert(str_contains($routes, "\$router->post('/admin/customers/create', [CustomerController::class, 'create'], 'customers.edit');"), 'POST-Route für Kundenanlage fehlt.');
$assert(str_contains($controller, 'public function create(): string'), 'Create-Methode fehlt im CustomerController.');
$assert(substr_count($controller, '(new CustomerFormService())->handle()') === 2, 'Create und Edit verwenden den Formularservice nicht gemeinsam.');
$assert(str_contains($service, "Auth::requirePermission('customers.edit')"), 'Berechtigungsprüfung fehlt im Formularservice.');
$assert(str_contains($service, 'csrf_check();'), 'CSRF-Prüfung fehlt im Formularservice.');
$assert(str_contains($service, "lastInsertIdForTable('customers')"), 'Audit-sichere Kunden-ID-Ermittlung fehlt.');
$assert(str_contains($service, "render('customers/form', get_defined_vars())"), 'Formularservice rendert die neue View nicht.');
$assert(!str_contains($service, 'w-customer-edit-form'), 'Kundenformular-Markup liegt noch im Service.');
$assert(str_contains($view, 'w-customer-edit-form'), 'Kundenformular-Markup fehlt in der View.');
$assert(str_contains($service, "'name_addition'=>trim((string)(\$_POST['name_addition'] ?? ''))"), 'Ergänzender Firmenname wird nicht gespeichert.');
$assert(str_contains($service, "'street_addition'=>trim((string)(\$_POST['street_addition'] ?? ''))"), 'Ergänzender Straßenname wird nicht gespeichert.');
$assert(str_contains($view, "'name_addition'=>'Ergänzender Firmenname'"), 'Feld für ergänzenden Firmennamen fehlt.');
$assert(str_contains($view, "'street_addition'=>'Straße 2. Zeile'"), 'Feld für die zweite Straßenzeile fehlt.');
$assert(strpos($view, "'legal_name'=>'Rechtlicher Name'") < strpos($view, "'name_addition'=>'Ergänzender Firmenname'"), 'Rechtlicher Name muss vor dem ergänzenden Firmennamen stehen.');
$assert(str_contains($view, "(string)\$fieldGroup['key'] === 'master' && !\$id"), 'UID-Prüfung wird bei der Neuanlage nicht im ersten Stammdatenbereich ausgegeben.');
$assert(str_contains($view, 'id="customerUidNumber" name="uid_number"'), 'UID-Eingabe fehlt im Kundenformular.');
$assert(str_contains($view, 'placeholder="z. B. ATU12345678" autofocus'), 'UID-Eingabe erhält bei der Neuanlage nicht den Startfokus.');
$assert(str_contains($view, "if (\$id) { echo '<div class=\"uk-width-1-2@m\"><label>UID-Nummer</label>"), 'UID-Prüfung fehlt beim Bearbeiten im Registerbereich.');
$assert(!str_contains($legacy, 'function wenzel_customer_form_page'), 'Legacy-Kundenformularfunktion ist noch vorhanden.');
$assert(!str_contains($legacy, "if (\$path === '/admin/customers/create' || \$path === '/admin/customers/edit')"), 'Legacy-Kundenformularroute ist noch vorhanden.');

echo "customer form new structure test passed\n";
