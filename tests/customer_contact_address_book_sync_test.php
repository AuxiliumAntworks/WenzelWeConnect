<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/CustomerContactController.php');
$service = (string)file_get_contents($root.'/app/Services/CustomerContactAddressBookService.php');
$oauth = (string)file_get_contents($root.'/app/Http/Controller/LeadMicrosoftOAuthController.php');
$legacy = (string)file_get_contents($root.'/public/index.php');
$legacy .= (string)file_get_contents(__DIR__.'/../app/Services/CustomerContactSchemaService.php');
$legacy .= file_get_contents(dirname(__DIR__).'/app/Services/M365ScopeService.php');

$view = (string)file_get_contents($root.'/app/Views/customer-contacts/edit.php');
$indexView = (string)file_get_contents($root.'/app/Views/customer-contacts/index.php');
$addressBookView = (string)file_get_contents($root.'/app/Views/customer-contacts/address-book.php');
$cronJobsView = (string)file_get_contents($root.'/app/Views/system/cron-jobs.php');
$mailAccountsView = (string)file_get_contents($root.'/app/Views/leads/mail-accounts.php');
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php');
$migration = (string)file_get_contents($root.'/_database/migrations/248_customer_contact_address_book_sync.sql');
$birthdayMigration = (string)file_get_contents($root.'/_database/migrations/249_customer_contact_birthday.sql');
$repairMigration = (string)file_get_contents($root.'/_database/migrations/250_customer_contact_address_book_sync_repair.sql');
$queueMigration = (string)file_get_contents($root.'/_database/migrations/251_customer_contact_address_book_queue.sql');
$cronWrapper = (string)file_get_contents($root.'/public/cron/customer-contact-address-book-sync/index.php');

$expectations = [
    '$router->post(\'/system/customer-contact/address-book-sync\', [CustomerContactController::class, \'syncAddressBook\'], \'customers.view\');' => $routes,
    '$router->post(\'/system/customer-contacts/address-book-sync-all\', [CustomerContactController::class, \'syncAllAddressBook\'], \'customers.view\');' => $routes,
    '$router->post(\'/system/customer-contacts/address-book-process-queue\', [CustomerContactController::class, \'processAddressBookQueue\'], \'customers.view\');' => $routes,
    '$router->get(\'/system/address-book-sync\', [CustomerContactController::class, \'addressBook\'], \'customers.view\');' => $routes,
    '$router->get(\'/cron/customer-contact-address-book-sync\', [CustomerContactController::class, \'addressBookQueueCron\'], Router::PUBLIC);' => $routes,
    'function syncAddressBook(): never' => $controller,
    'function syncAllAddressBook(): never' => $controller,
    'function addressBookQueueCron(): never' => $controller,
    'function processAddressBookQueue(): never' => $controller,
    'lastInsertIdForTable(\'customer_contacts\')' => $controller,
    'App\\Services\\CronStatusService::record(\\App\\Core\\Database::pdo(), \'customer_contact_address_book_queue\'' => $controller,
    'App\\Services\\CronStatusService::record(\\App\\Core\\Database::pdo(), \'customer_contact_address_book_reconciliation\'' => $controller,
    '\'&reason=\'.rawurlencode($reason)' => $controller,
    'function addressBook(): string' => $controller,
    'function normalizeBirthday' => $controller,
    '\'birthday\' => $birthday' => $controller,
    'CustomerContactAddressBookService' => $controller,
    'syncAddressBookAutomatically' => $controller,
    'https://graph.microsoft.com/v1.0/me/contacts' => $service,
    '\'PATCH\'' => $service,
    '\'POST\'' => $service,
    'customer_contact_address_book_sync' => $service,
    '\'businessPhones\' => $businessPhones' => $service,
    '\'mobilePhone\'' => $service,
    '\'businessAddress\'' => $service,
    '$businessAddress[\'state\'] = $region' => $service,
    '$payload[\'businessHomePage\'] = $website' => $service,
    '$payload[\'birthday\'] = $birthday' => $service,
    '\'/system/customers/show?id=\'' => $service,
    '\'personalNotes\' => $personalNotes' => $service,
    '\'categories\' => [\'WeConnect Kontakt\']' => $service,
    '\'sync_state\' => $syncState' => $service,
    'function syncIfAvailable' => $service,
    'function syncAssignedUsers' => $service,
    'function syncAllForUser' => $service,
    'function processQueue' => $service,
    'function reconcileAssignedContacts' => $service,
    'function queueOverview' => $service,
    'finishQueueJob($pdo, $jobId, $revision, \'skipped\'' => $service,
    'function enqueueJob' => $service,
    'customer_contact_address_book_queue' => $service,
    'GET_LOCK(\'".self::QUEUE_LOCK_NAME."\',0)' => $service,
    'QUEUE_MAX_ATTEMPTS' => $service,
    'App\\Core\\DatabaseSchema::cachedTableExists($pdo, \'customer_contact_address_book_sync\')' => $service,
    'default_sales_contact_id' => $service,
    'sales_external' => $service,
    'wenzel_contacts' => $service,
    'is_sales=1' => $service,
    'function fieldSalesContactId' => $service,
    'LOWER(TRIM(wc.email))=LOWER(TRIM(u.email))' => $service,
    'last_status="error"' => $service,
    '\'contacts\' => \'openid profile email offline_access User.Read Contacts.ReadWrite\'' => $legacy,
    '\'contacts\'' => $oauth,
    '\\App\\Services\\M365ScopeService::join([(string)$profile[\'scope\'],\'Contacts.ReadWrite\'])' => $oauth,
    '$mode===\'renew\'||$mode===\'contacts\'' => $oauth,
    'Adressbuch-Zugriff freigeben' => $view,
    'Änderungen ausstehend' => $view,
    '<dt>Webseite</dt>' => $view,
    '<dt>Geburtstag</dt>' => $view,
    '<h3 class="uk-margin-remove">Details</h3>' => $view,
    'type="date" name="birthday"' => $view,
    'direkter Link zum Unternehmen in WeConnect' => $view,
    'Alle Kontakte einreihen' => $indexView,
    'Synchronisierung eingereiht' => $indexView,
    'Grund:' => $addressBookView,
    'Zugriff freigegeben' => $addressBookView,
    'Alle Kontakte einreihen' => $addressBookView,
    'Queue-Status' => $addressBookView,
    'Administrative Überwachung' => $addressBookView,
    'Queue jetzt verarbeiten' => $addressBookView,
    'Automatischer Komplettabgleich' => $addressBookView,
    'Erfolgreich synchronisiert' => $addressBookView,
    '\'skipped\' => \'übersprungen\'' => $addressBookView,
    'Contacts.ReadWrite' => $addressBookView,
    'Adressbuch-Queue:' => $cronJobsView,
    'Adressbuch freigegeben' => $mailAccountsView,
    'Adressbuch-Berechtigung fehlt' => $mailAccountsView,
    'Adressbuch-Zugriff freigeben' => $mailAccountsView,
    'mode=contacts&connection_id=' => $mailAccountsView,
    'Adressbuch-Synchronisierung' => $layout,
    'SubmenuLinkRenderer::item(\'/system/address-book-sync\',' => $layout,
    'Auth::can(\'customers.view\')' => $layout,
    'customer_contact_address_book_sync' => $migration,
    'payload_hash CHAR(64)' => $migration,
    'last_status VARCHAR(30)' => $migration,
    'ADD COLUMN IF NOT EXISTS payload_hash CHAR(64)' => $repairMigration,
    'ADD COLUMN IF NOT EXISTS last_status VARCHAR(30)' => $repairMigration,
    'CREATE TABLE IF NOT EXISTS customer_contact_address_book_queue' => $queueMigration,
    'UNIQUE KEY uq_contact_address_book_queue_target' => $queueMigration,
    '/cron/customer-contact-address-book-sync' => $cronWrapper,
    '$router->get(\'/cron/customer-contact-address-book-sync/index.php\', [CustomerContactController::class, \'addressBookQueueCron\'], Router::PUBLIC);' => $routes,
    '/system/system/cron-jobs' => (string)file_get_contents($root.'/app/Views/system/oauth-login.php'),
    'ADD COLUMN IF NOT EXISTS birthday DATE NULL' => $birthdayMigration,
    '\'birthday\' => \'DATE NULL\'' => $legacy,
];

foreach ($expectations as $needle => $haystack) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Missing address book sync structure: {$needle}\n");
        exit(1);
    }
}

foreach ([
    '$savedContactId = $id > 0 ? $id : (int)$pdo->lastInsertId();',
    '$this->syncAddressBookAutomatically((int)$pdo->lastInsertId());',
] as $unsafeInsertIdUsage) {
    if (str_contains($controller, $unsafeInsertIdUsage)) {
        fwrite(STDERR, "Unsafe audited PDO insert ID usage remains: {$unsafeInsertIdUsage}\n");
        exit(1);
    }
}

$contactFormPosition = strpos($view, '<form method="post" class="w-contact-edit-form">');
$addressBookPosition = strpos($view, '<h3 class="uk-margin-remove">Microsoft-Adressbuch</h3>');
if ($contactFormPosition === false || $addressBookPosition === false || $addressBookPosition < $contactFormPosition) {
    fwrite(STDERR, 'Microsoft address book section must be placed after the contact form.
');
    exit(1);
}

if (!function_exists('offer_setting_value')) {
    function offer_setting_value(string $key, string $default = ''): string
    {
        return $key === 'app_url' ? 'https://weconnect.example.test' : $default;
    }
}
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
require_once $root.'/app/Helpers/helpers.php';
require_once $root.'/app/Services/CustomerContactAddressBookService.php';
$serviceInstance = new \App\Services\CustomerContactAddressBookService();
$payloadMethod = new ReflectionMethod($serviceInstance, 'graphPayload');
$payload = $payloadMethod->invoke($serviceInstance, [
    'customer_id' => 42,
    'first_name' => 'Erika',
    'last_name' => 'Muster',
    'email' => 'erika@example.test',
    'customer_region_name' => 'Steiermark',
    'customer_website' => 'https://example.test',
    'birthday' => '1985-04-12',
    'note' => 'Bevorzugt Anrufe am Vormittag.',
]);
if (
    ($payload['businessAddress']['state'] ?? '') !== 'Steiermark'
    || ($payload['businessHomePage'] ?? '') !== 'https://example.test'
    || ($payload['birthday'] ?? '') !== '1985-04-12T00:00:00Z'
    || !str_contains((string)($payload['personalNotes'] ?? ''), 'https://weconnect.example.test/system/customers/show?id=42')
) {
    fwrite(STDERR, 'Address book optional field mapping failed.
');
    exit(1);
}

$emptyEditorPayload = $payloadMethod->invoke($serviceInstance, [
    'customer_id' => 131,
    'note' => '{"time":1784038154085,"blocks":[],"version":"2.31.6"}',
]);
if (
    ($emptyEditorPayload['personalNotes'] ?? '') !== 'WeConnect Unternehmen: https://weconnect.example.test/system/customers/show?id=131'
    || str_contains((string)($emptyEditorPayload['personalNotes'] ?? ''), '{"time"')
) {
    fwrite(STDERR, 'Empty Editor.js notes must not be sent as JSON.
');
    exit(1);
}

$editorPayload = $payloadMethod->invoke($serviceInstance, [
    'customer_id' => 131,
    'note' => '{"time":1784038154085,"blocks":[{"type":"paragraph","data":{"text":"Wichtiger Kontakt<br>Rückruf am Vormittag"}}],"version":"2.31.6"}',
]);
if (
    !str_contains((string)($editorPayload['personalNotes'] ?? ''), 'Wichtiger Kontakt
Rückruf am Vormittag')
    || str_contains((string)($editorPayload['personalNotes'] ?? ''), '"blocks"')
) {
    fwrite(STDERR, 'Editor.js notes must be sent as readable plain text.
');
    exit(1);
}

echo 'customer_contact_address_book_sync_test: ok
';
