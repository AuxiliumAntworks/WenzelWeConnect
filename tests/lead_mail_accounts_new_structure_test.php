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
$assert(str_contains($routes, "\$router->get('/admin/leads/mail-accounts', [LeadMailAccountController::class, 'index'], 'customers.edit');"), 'Mailkontenseite ist nicht registriert.');
foreach ($actions as $suffix => $method) {
    $path = '/admin/leads/mail-accounts/'.$suffix;
    $assert(str_contains($routes, "\$router->post('".$path."', [LeadMailAccountController::class, '".$method."'], 'customers.edit');"), 'POST-Route fehlt: '.$path);
    $assert(str_contains($controller, 'public function '.$method.'(): void'), 'Controller-Methode fehlt: '.$method);
}
$assert(substr_count($service, 'csrf_check();') === 6, 'Jede mutierende Mailkonto-Aktion muss CSRF prüfen.');
$assert(str_contains($service, 'wenzel_m365_shared_mailbox_verify_read'), 'Shared-Mailbox-Verifikation fehlt.');
$assert(str_contains($service, "Auth::requirePermission('customers.edit')"), 'Berechtigungsprüfung fehlt.');
$assert(str_contains($service, "render('leads/mail-accounts', get_defined_vars())"), 'Mailkonten-Service rendert die neue View nicht.');
$assert(!str_contains($service, 'Microsoft-Konten und Postfächer'), 'Mailkonten-Markup liegt noch im Service.');
$assert(str_contains($view, 'Microsoft-Konten und Postfächer'), 'Mailkonten-Markup fehlt in der View.');
$assert(!str_contains($legacy, "if(in_array(\$path,['/admin/leads/mail-accounts'"), 'Legacy-Mailkontenblock ist noch vorhanden.');

echo "lead mail accounts new structure test passed\n";
