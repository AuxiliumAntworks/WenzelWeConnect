<?php
declare(strict_types=1);
$root=dirname(__DIR__);$routes=(string)file_get_contents($root.'/app/Http/routes.php');$controller=(string)file_get_contents($root.'/app/Http/Controller/SystemAdministrationController.php');$view=(string)file_get_contents($root.'/app/Views/system/european-holidays.php');$legacy=(string)file_get_contents($root.'/public/index.php');
foreach ([
    "->get('/system/settings/european-holidays', [SystemAdministrationController::class, 'europeanHolidays'], Router::LOGIN)"=>$routes,
    "->get('/system/tools/european-holidays', [SystemAdministrationController::class, 'europeanHolidays'], Router::LOGIN)"=>$routes,
    'EuropeanHolidayService::ensureSeeded'=>$controller,
    'EuropeanHolidayService::upcoming'=>$controller,
    'Keine kommenden Feiertage gefunden.'=>$view,
] as $needle=>$haystack){if(!str_contains($haystack,$needle)){throw new RuntimeException('missing european holiday invariant: '.$needle);}}
if(str_contains($legacy,"if (\$path === '/system/tools/european-holidays')")){throw new RuntimeException('active legacy european holidays route remains');}
foreach(['Legacy reference; handled by SystemAdministrationController','EuropeanHolidayService::upcoming($pdo, 8)','Feiertag oder Land suchen'] as $needle){if(str_contains($legacy,$needle)){throw new RuntimeException('legacy european holidays implementation remains: '.$needle);}}
echo "european_holidays_new_structure_test: ok\n";
