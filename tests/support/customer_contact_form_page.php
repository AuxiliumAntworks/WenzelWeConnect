<?php
declare(strict_types=1);
// Testseite für Ansprechpartner-Masken und -Liste (Nutzerauftrag 19.11.2026): echte Views und Assets, synthetische Daten,
// keine Datenbank. Aufruf über php -S mit diesem Skript als Router (siehe customer_contact_additional_fields_browser_test.cjs).

$root = dirname(__DIR__, 2);
$path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
if (preg_match('#^/(assets|vendor|storage/fonts)/#', $path)) {
    $file = realpath($root.'/public'.$path) ?: realpath($root.$path);
    if ($file === false || !is_file($file)) { http_response_code(404); return true; }
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml', 'woff2' => 'font/woff2', 'woff' => 'font/woff'];
    header('Content-Type: '.($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);
    return true;
}
require $root.'/vendor/autoload.php';
require_once $root.'/app/Helpers/helpers.php';
if (!function_exists('checked')) { function checked(bool $value): string { return $value ? ' checked' : ''; } }
if (!function_exists('selected')) { function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; } }
if (!function_exists('csrf_field')) { function csrf_field(): string { return '<input type="hidden" name="_csrf" value="test">'; } }

function page_start(string $title, string $subtitle = ''): void
{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>'
        .'<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/company-picker.css">'
        .'<link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/assets/admin/company-picker.js"></script></head>'
        .'<body class="wc-design-system"><main class="uk-container" style="padding-top:16px;padding-bottom:16px"><h1>'.e($title).'</h1><p class="w-muted">'.e($subtitle).'</p>';
}
function page_end(): void
{
    echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/country-select.js"></script></body></html>';
}

$columns = array_fill_keys(['id', 'customer_id', 'customer_address_id', 'salutation', 'title', 'first_name', 'last_name', 'position', 'department', 'email', 'phone', 'mobile', 'birthday',
    'is_primary', 'is_offer_contact', 'is_invoice_contact', 'is_operations_contact', 'note', 'cas_notes', 'status',
    'email_2', 'phone_2', 'phone_private', 'language_code', 'is_dunning_contact', 'is_cmr_contact', 'is_payment_advice_contact',
    'is_function_mailbox', 'function_label'], ['Type' => 'varchar']);
if (isset($_GET['premigration'])) {
    foreach (['email_2', 'phone_2', 'phone_private', 'language_code', 'is_dunning_contact', 'is_cmr_contact', 'is_payment_advice_contact', 'is_function_mailbox', 'function_label'] as $column) unset($columns[$column]);
}
// Funktionspostfach (Migration 522): ?pre522 blendet nur dessen Spalten aus.
if (isset($_GET['pre522'])) { unset($columns['is_function_mailbox'], $columns['function_label']); }
$branches = [['id' => 11, 'label' => 'Lager Wels, Hauptstraße 1, 4600 Wels, Österreich'], ['id' => 12, 'label' => 'Niederlassung mit sehr langem Namen für die Prüfung des Umbruchs, Industriezeile 123, 4020 Linz, Österreich']];

if ($path === '/system/customer-contact/branches') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'items' => (int)($_GET['customer_id'] ?? 0) === 7 ? $branches : []]);
    return true;
}
if ($path === '/system/customers/search') {
    header('Content-Type: application/json');
    echo json_encode(['items' => [['id' => 7, 'name' => 'Muster GmbH', 'short' => 'MUS', 'meta' => 'Graz']]]);
    return true;
}

$renderer = new App\Views\ViewRenderer();
if ($path === '/create') {
    echo $renderer->render('customer-contacts/create', ['tablesUnavailable' => false, 'error' => (string)($_GET['error'] ?? ''), 'contactColumns' => $columns]);
    return true;
}
if ($path === '/list') {
    // Kontaktliste mit Person und Funktionspostfach (Migration 522).
    $rows = [
        ['id' => 1, 'customer_id' => 7, 'customer_name' => 'Muster GmbH', 'main_customer_number' => '1000', 'customer_city' => 'Graz', 'title' => '', 'first_name' => 'Erika', 'last_name' => 'Muster', 'email' => 'erika@example.test', 'status' => 'active', 'is_primary' => 1, 'is_function_mailbox' => 0, 'function_label' => ''],
        ['id' => 2, 'customer_id' => 7, 'customer_name' => 'Muster GmbH', 'main_customer_number' => '1000', 'customer_city' => 'Graz', 'title' => '', 'first_name' => '', 'last_name' => '', 'email' => 'rechnung@example.test', 'status' => 'active', 'is_primary' => 1, 'is_invoice_contact' => 1, 'is_dunning_contact' => 1, 'is_function_mailbox' => 1, 'function_label' => 'Rechnungen, Mahnung'],
    ];
    echo $renderer->render('customer-contacts/index', ['contacts' => $rows, 'contactTotal' => 2, 'pagination' => App\Services\PaginationService::state($_GET, 2, 25), 'addressBookContext' => [], 'error' => '', 'tablesUnavailable' => false, 'loadErrorReference' => '']);
    return true;
}
$filled = isset($_GET['filled']);
$contact = [
    'salutation' => 'frau', 'title' => $filled ? 'Mag.' : '', 'first_name' => 'Erika', 'last_name' => 'Muster', 'position' => $filled ? 'Leitung' : '', 'department' => $filled ? 'Disposition' : '',
    'email' => 'erika@example.test', 'phone' => $filled ? '+43 316 123456' : '', 'mobile' => $filled ? '0664 1234567' : '', 'birthday' => '',
    'is_primary' => 1, 'is_offer_contact' => 0, 'is_invoice_contact' => 1, 'is_operations_contact' => 0, 'note' => '', 'cas_notes' => '', 'status' => 'active',
    'customer_address_id' => $filled ? 12 : null, 'email_2' => $filled ? 'erika.privat.mit.einer.sehr.langen.adresse@example.test' : '', 'phone_2' => $filled ? '+43 732 9999' : '',
    'phone_private' => $filled ? '+43 664 7654321' : '', 'language_code' => $filled ? 'pl' : '', 'is_dunning_contact' => $filled ? 1 : 0, 'is_cmr_contact' => $filled ? 1 : 0, 'is_payment_advice_contact' => 0,
    'is_function_mailbox' => isset($_GET['mailbox']) ? 1 : 0, 'function_label' => isset($_GET['mailbox']) && !isset($_GET['labelerror']) ? 'Rechnungen, Mahnung' : '',
];
if (isset($_GET['mailbox'])) { $contact['salutation'] = ''; $contact['first_name'] = ''; $contact['last_name'] = ''; $contact['email'] = 'rechnung@example.test'; }
echo $renderer->render('customer-contacts/edit', [
    'customer' => ['name' => 'Muster GmbH', 'main_customer_number' => '1000'], 'customerId' => 7, 'contactId' => 0, 'contact' => $contact,
    'errors' => isset($_GET['labelerror']) ? [App\Services\CustomerContactFunctionMailbox::LABEL_ERROR] : [], 'saveErrorReference' => '', 'addressBook' => [], 'branchOptions' => $branches, 'contactColumns' => $columns,
]);
return true;
