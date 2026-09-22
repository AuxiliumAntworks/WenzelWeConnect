<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/LeadMailAccountController.php');
$service = file_get_contents($root . '/app/Services/LeadMailAccountService.php');
$view = file_get_contents($root . '/app/Views/leads/mail-accounts.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$actions = [
    'add-mailbox' => 'addMailbox',
    'update-mailbox' => 'updateMailbox',
    'remove-mailbox' => 'removeMailbox',
    'set-default' => 'setDefault',
    'set-default-sender' => 'setDefaultSender',
    'disconnect' => 'disconnect',
];
$assert(str_contains($routes, "\$router->get('/system/leads/mail-accounts', [LeadMailAccountController::class, 'index'], 'customers.edit');"), 'Mailkontenseite ist nicht registriert.');
foreach ($actions as $suffix => $method) {
    $path = '/system/leads/mail-accounts/'.$suffix;
    $assert(str_contains($routes, "\$router->post('".$path."', [LeadMailAccountController::class, '".$method."'], 'customers.edit');"), 'POST-Route fehlt: '.$path);
    $assert(str_contains($controller, 'public function '.$method.'(): void'), 'Controller-Methode fehlt: '.$method);
}
$assert(str_contains($controller, '\csrf_check();') && substr_count($controller, '$this->mutate(') === 6, 'Jede mutierende Mailkonto-Aktion muss CSRF prüfen.');
$assert(str_contains($service, '\App\Services\M365SharedMailboxService::verifyRead'), 'Shared-Mailbox-Verifikation fehlt.');
$assert(str_contains($controller, "Auth::requirePermission('customers.edit')"), 'Berechtigungsprüfung fehlt.');
$assert(str_contains($controller, "render('leads/mail-accounts', LeadMailAccountService::pageData"), 'Mailkonten-Service rendert die neue View nicht.');
$assert(!str_contains($service, 'Microsoft-Konten und Postfächer'), 'Mailkonten-Markup liegt noch im Service.');
$assert(str_contains($view, 'Microsoft-Konten und Postfächer'), 'Mailkonten-Markup fehlt in der View.');
$assert(!str_contains($legacy, "if(in_array(\$path,['/system/leads/mail-accounts'"), 'Legacy-Mailkontenblock ist noch vorhanden.');

echo "lead mail accounts new structure test passed\n";
