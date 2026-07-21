<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$source = file_get_contents($root.'/public/index.php');
$controllerSource = file_get_contents($root.'/app/Http/Controller/MailSettingsController.php');
$migration = file_get_contents($root.'/_database/migrations/234_mail_settings_permission.sql');
if ($source === false || $controllerSource === false || $migration === false) {
    fwrite(STDERR, "mail permission files could not be read\n");
    exit(1);
}
$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$routes = [
    '/admin/settings/mail/run-sales-reminders',
];
foreach ($routes as $route) {
    $start = strpos($source, "if (\$path === '".$route."')");
    if ($start === false) { $fail('mail route missing: '.$route); }
    $block = substr($source, $start, 700);
    $login = strpos($block, 'require_login();');
    $permission = strpos($block, "Auth::requirePermission('settings.mail');");
    if ($login === false || $permission === false || $login > $permission) {
        $fail('settings.mail guard missing or misplaced: '.$route);
    }
}

if (!str_contains($controllerSource, 'require_login();') || !str_contains($controllerSource, "Auth::requirePermission('settings.mail');")) {
    $fail('settings.mail guard missing from mail settings controller');
}
if (str_contains($source, 'wenzel_mail_settings_dispatch') || str_contains($controllerSource, 'wenzel_mail_settings_dispatch')) {
    $fail('legacy mail settings dispatch must be removed');
}
$routeSource = file_get_contents($root.'/app/Http/routes.php');
if ($routeSource === false
    || !str_contains($routeSource, "get('/admin/settings/mail', [MailSettingsController::class, 'index'], 'settings.mail')")
    || !str_contains($routeSource, "post('/admin/settings/mail', [MailSettingsController::class, 'index'], 'settings.mail')")
    || !str_contains($routeSource, "get('/admin/settings/mail/oauth/start', [MailSettingsController::class, 'oauthStart'], 'settings.mail')")
    || !str_contains($routeSource, "get('/admin/settings/mail/oauth/callback', [MailSettingsController::class, 'oauthCallback'], 'settings.mail')")
    || !str_contains($routeSource, "get('/admin/settings/mail/oauth/disconnect', [MailSettingsController::class, 'oauthDisconnect'], 'settings.mail')")) {
    $fail('declarative mail settings routes missing settings.mail guard');
}

foreach (['oauthStart', 'oauthCallback', 'oauthDisconnect'] as $method) {
    if (!str_contains($controllerSource, 'public function '.$method.'(): never')) {
        $fail('OAuth controller method missing: '.$method);
    }
}
if (substr_count($controllerSource, 'wenzel_require_mail_credentials_superadmin();') < 2
    || !str_contains($controllerSource, 'private function requireOAuthAdministration(): void')) {
    $fail('OAuth controller lacks centralized superadmin guard');
}
foreach (['oauth/start', 'oauth/callback', 'oauth/disconnect'] as $routePart) {
    if (str_contains($source, "if (\$path === '/admin/settings/mail/".$routePart."')")) {
        $fail('legacy OAuth route must be removed: '.$routePart);
    }
}

foreach ([
    'wenzel_mail_smtp_credentials_change_requested()',
    "\$mailSettingsAction === 'test_smtp_connection'",
    "\$save('offer_mail_archive_bcc'",
] as $requiredSource) {
    if (!str_contains($controllerSource, $requiredSource)) { $fail('mail protection missing: '.$requiredSource); }
}
foreach ([
    "'settings.mail'", "r.code IN ('admin', 'superadmin', 'sysadmin')",
    'INSERT IGNORE INTO role_permissions', 'ON DUPLICATE KEY UPDATE',
] as $requiredSql) {
    if (!str_contains($migration, $requiredSql)) { $fail('migration requirement missing: '.$requiredSql); }
}

fwrite(STDOUT, "mail settings permission test passed\n");
