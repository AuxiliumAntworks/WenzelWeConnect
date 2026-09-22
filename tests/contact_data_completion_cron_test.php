<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$wrapper = (string)file_get_contents($root.'/public/cron/contact-data-completion/index.php');
$frontController = (string)file_get_contents($root.'/public/index.php');
$cronController = (string)file_get_contents($root.'/app/Http/Controller/SystemCronController.php');
$settingsView = (string)file_get_contents($root.'/app/Views/settings/contact-data-completion.php');

foreach ([
    'PHP_SAPI === \'cli\'' => $wrapper,
    'str_starts_with((string)$argument, \'--key=\')' => $wrapper,
    '$_SERVER[\'REQUEST_URI\'] = \'/cron/contact-data-completion\';' => $wrapper,
    'App\\Services\\CronAccessService::key(\\App\\Core\\Database::pdo())' => $cronController,
    'App\\Services\\CronAccessService::provided($_GET, $_SERVER)' => $cronController,
    'header(\'Cache-Control: no-store\')' => $cronController,
    '/system/system/cron-jobs' => $settingsView,
    'System-Cron-Schlüssel' => $settingsView,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Cron-Invariante fehlt: '.$needle);
    }
}

if (str_contains($frontController,'if ($path === \'/cron/contact-data-completion\')')) { throw new RuntimeException('Kontaktdaten-Cron liegt noch im Frontcontroller.'); }

if (str_contains($settingsView, '/cron/contact-data-completion?key=')) {
    throw new RuntimeException('Der Cron-Schlüssel darf in der Oberfläche nicht als URL-Parameter empfohlen werden.');
}

echo 'contact data completion cron test passed
';
