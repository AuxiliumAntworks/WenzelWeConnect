<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$wrapper = (string)file_get_contents($root.'/public/cron/mssql-address-jobs/index.php');
$frontController = (string)file_get_contents($root.'/public/index.php');
$cronController = (string)file_get_contents($root.'/app/Http/Controller/SystemCronController.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/SystemAdministrationController.php');
$view = (string)file_get_contents($root.'/app/Views/system/mssql-contacts.php');

foreach ([
    'str_starts_with($arg, \'--key=\')' => $wrapper,
    '$_SERVER[\'REQUEST_URI\'] = \'/cron/mssql-address-jobs\';' => $wrapper,
    'App\\Services\\CronAccessService::key(\\App\\Core\\Database::pdo())' => $cronController,
    'App\\Services\\CronAccessService::provided($_GET, $_SERVER)' => $cronController,
    'dirname(__DIR__, 3).\'/public/cron/mssql-address-jobs/index.php\'' => $view,
    '--key=&lt;System-Cron-Schlüssel&gt;' => $view,
    '/system/system/cron-jobs' => $view,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('MSSQL-Cron-Invariante fehlt: '.$needle);
    }
}

if (str_contains($frontController,'if ($path === \'/cron/mssql-address-jobs\')')) { throw new RuntimeException('MSSQL-Cron liegt noch im Frontcontroller.'); }

if (str_contains($view, '/cron/mssql-address-jobs?key=')) {
    throw new RuntimeException('Der MSSQL-Cron-Schlüssel darf nicht mehr als URL-Parameter empfohlen werden.');
}

echo 'MSSQL address jobs cron test passed
';
