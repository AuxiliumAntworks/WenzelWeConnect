<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$source = file_get_contents($root.'/public/index.php');
$migration = file_get_contents($root.'/_database/migrations/234_mail_settings_permission.sql');
if ($source === false || $migration === false) {
    fwrite(STDERR, "mail permission files could not be read\n");
    exit(1);
}
$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$routes = [
    '/admin/settings/mail/oauth/start',
    '/admin/settings/mail/oauth/callback',
    '/admin/settings/mail/oauth/disconnect',
    '/admin/settings/mail/run-sales-reminders',
    '/admin/settings/mail',
];
foreach ($routes as $route) {
    $start = strpos($source, "if (\$path === '".$route."')");
    if ($start === false) { $fail('mail route missing: '.$route); }
    $block = substr($source, $start, 700);
    $login = strpos($block, 'require_admin();');
    $permission = strpos($block, "Auth::requirePermission('settings.mail');");
    if ($login === false || $permission === false || $login > $permission) {
        $fail('settings.mail guard missing or misplaced: '.$route);
    }
}

foreach (['oauth/start', 'oauth/callback', 'oauth/disconnect'] as $routePart) {
    $start = strpos($source, "if (\$path === '/admin/settings/mail/".$routePart."')");
    $block = $start === false ? '' : substr($source, $start, 700);
    if (!str_contains($block, 'wenzel_require_mail_credentials_superadmin();')) {
        $fail('OAuth route lacks superadmin guard: '.$routePart);
    }
}

foreach ([
    'wenzel_mail_smtp_credentials_change_requested()',
    "\$mailSettingsAction === 'test_smtp_connection'",
    "\$save('offer_mail_archive_bcc'",
] as $requiredSource) {
    if (!str_contains($source, $requiredSource)) { $fail('mail protection missing: '.$requiredSource); }
}
foreach ([
    "'settings.mail'", "r.code IN ('admin', 'superadmin', 'sysadmin')",
    'INSERT IGNORE INTO role_permissions', 'ON DUPLICATE KEY UPDATE',
] as $requiredSql) {
    if (!str_contains($migration, $requiredSql)) { $fail('migration requirement missing: '.$requiredSql); }
}

fwrite(STDOUT, "mail settings permission test passed\n");
