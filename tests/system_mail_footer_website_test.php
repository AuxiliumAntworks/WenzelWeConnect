<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$frontController = (string)file_get_contents($root.'/public/index.php');
$frontController .= file_get_contents(dirname(__DIR__).'/app/Services/SystemMailTemplateService.php');

$settingsView = (string)file_get_contents($root.'/app/Views/settings/mail.php');
$migration = (string)file_get_contents($root.'/_database/migrations/301_system_mail_footer_website.sql');
$oldFooter = 'Diese Nachricht wurde automatisch über Wenzel WeConnect versendet.';

if (!str_contains($frontController, 'App\\Services\\SettingsReader::offer(\\App\\Core\\Database::optionalPdo(), \'system_mail_template_footer\', \'wenzel-logistics.com\')')) {
    fwrite(STDERR, 'System mail footer runtime fallback is not the website.
');
    exit(1);
}
if (!str_contains($settingsView, 'system_mail_template_footer\',\'wenzel-logistics.com\'')) {
    fwrite(STDERR, 'System mail settings fallback is not the website.
');
    exit(1);
}
foreach (['setting_value = \'wenzel-logistics.com\'', 'setting_key = \'system_mail_template_footer\'', "setting_value = '{$oldFooter}'"] as $needle) {
    if (!str_contains($migration, $needle)) {
        fwrite(STDERR, "Missing guarded system mail footer migration invariant: {$needle}\n");
        exit(1);
    }
}

echo 'system_mail_footer_website_test: ok
';
