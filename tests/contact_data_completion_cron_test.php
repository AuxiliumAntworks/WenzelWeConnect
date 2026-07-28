<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$wrapper = (string)file_get_contents($root.'/public/cron/contact-data-completion/index.php');
$frontController = (string)file_get_contents($root.'/public/index.php');
$settingsView = (string)file_get_contents($root.'/app/Views/settings/contact-data-completion.php');

foreach ([
    "PHP_SAPI === 'cli'" => $wrapper,
    "str_starts_with((string)\$argument, '--key=')" => $wrapper,
    "\$_SERVER['REQUEST_URI'] = '/cron/contact-data-completion';" => $wrapper,
    'wenzel_system_cron_key()' => $frontController,
    'wenzel_cron_provided_key()' => $frontController,
    "header('Cache-Control: no-store')" => $frontController,
    '/admin/system/cron-jobs' => $settingsView,
    'System-Cron-Schlüssel' => $settingsView,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Cron-Invariante fehlt: '.$needle);
    }
}

if (str_contains($settingsView, '/cron/contact-data-completion?key=')) {
    throw new RuntimeException('Der Cron-Schlüssel darf in der Oberfläche nicht als URL-Parameter empfohlen werden.');
}

echo "contact data completion cron test passed\n";
