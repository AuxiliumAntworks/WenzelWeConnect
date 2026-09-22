<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$source = file_get_contents($root.'/public/index.php');
$controllerSource = file_get_contents($root.'/app/Http/Controller/MailSettingsController.php');
$migration = file_get_contents($root.'/_database/migrations/234_mail_settings_permission.sql');
if ($source === false || $controllerSource === false || $migration === false) {
    fwrite(STDERR, 'mail permission files could not be read
');
    exit(1);
}
$fail = static function (string $message): never {
    fwrite(STDERR, $message.'
');
    exit(1);
};

if (!str_contains($controllerSource, 'require_login();') || !str_contains($controllerSource, 'Auth::requirePermission(\'settings.mail\');')) {
    $fail('settings.mail guard missing from mail settings controller');
}
if (str_contains($source, 'wenzel_mail_settings_dispatch') || str_contains($controllerSource, 'wenzel_mail_settings_dispatch')) {
    $fail('legacy mail settings dispatch must be removed');
}
$routeSource = file_get_contents($root.'/app/Http/routes.php');
if ($routeSource === false
    || !str_contains($routeSource, 'get(\'/system/settings/mail\', [MailSettingsController::class, \'index\'], \'settings.mail\')')
    || !str_contains($routeSource, 'post(\'/system/settings/mail\', [MailSettingsController::class, \'index\'], \'settings.mail\')')
    || !str_contains($routeSource, 'get(\'/system/settings/mail/oauth/start\', [MailSettingsController::class, \'oauthStart\'], \'settings.mail\')')
    || !str_contains($routeSource, 'get(\'/system/settings/mail/oauth/callback\', [MailSettingsController::class, \'oauthCallback\'], \'settings.mail\')')
    || !str_contains($routeSource, 'get(\'/system/settings/mail/oauth/disconnect\', [MailSettingsController::class, \'oauthDisconnect\'], \'settings.mail\')')
    || !str_contains($routeSource, 'get(\'/system/settings/mail/run-sales-reminders\', [MailSettingsController::class, \'runSalesReminders\'], [\'settings.mail\',\'offers.mail\'])')) {
    $fail('declarative mail settings routes missing settings.mail guard');
}
if(str_contains($source,'if ($path === \'/system/settings/mail/run-sales-reminders\')')){$fail('Reminder-Route liegt noch im Frontcontroller.');}

foreach (['oauthStart', 'oauthCallback', 'oauthDisconnect'] as $method) {
    if (!str_contains($controllerSource, 'public function '.$method.'(): never')) {
        $fail('OAuth controller method missing: '.$method);
    }
}
if (substr_count($controllerSource, '$this->requireCredentialsAdministration();') < 2
    || !str_contains($controllerSource, 'private function requireOAuthAdministration(): void')) {
    $fail('OAuth controller lacks centralized superadmin guard');
}
foreach (['oauth/start', 'oauth/callback', 'oauth/disconnect'] as $routePart) {
    if (str_contains($source, 'if ($path === \'/system/settings/mail/'.$routePart.'\')')) {
        $fail('legacy OAuth route must be removed: '.$routePart);
    }
}

foreach ([
    'App\\Services\\MailCredentialChangeService::changed($pdo, $_POST)',
    '$mailSettingsAction === \'test_smtp_connection\'',
    '$save(\'offer_mail_archive_bcc\'',
] as $requiredSource) {
    if (!str_contains($controllerSource, $requiredSource)) { $fail('mail protection missing: '.$requiredSource); }
}
foreach ([
    '\'settings.mail\'', 'r.code IN (\'admin\', \'superadmin\', \'sysadmin\')',
    'INSERT IGNORE INTO role_permissions', 'ON DUPLICATE KEY UPDATE',
] as $requiredSql) {
    if (!str_contains($migration, $requiredSql)) { $fail('migration requirement missing: '.$requiredSql); }
}

fwrite(STDOUT, 'mail settings permission test passed
');
