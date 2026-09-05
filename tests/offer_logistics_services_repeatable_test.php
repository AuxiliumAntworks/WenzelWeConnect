<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$migration = file_get_contents($root.'/_database/migrations/260_offer_logistics_services_repeatable.sql');
$actionService = file_get_contents($root.'/app/Services/OfferBlockActionService.php');
$numbering = file_get_contents($root.'/app/Services/OfferBlockNumberingService.php');

foreach ([$migration, $actionService, $numbering] as $source) {
    if (!is_string($source)) {
        throw new RuntimeException('required logistics repeatability source unavailable');
    }
}

if (!preg_match(
    "/UPDATE\\s+offer_blocks\\s+SET\\s+is_repeatable\\s*=\\s*1[\\s\\S]*WHERE\\s+code\\s*=\\s*'logistics\\.services'/i",
    $migration
)) {
    throw new RuntimeException('Logistik-Leistungen werden nicht als wiederholbarer Baustein migriert');
}

if (!str_contains($actionService, "if (empty(\$block['is_repeatable']))")) {
    throw new RuntimeException('Der Ladehandler berücksichtigt die Wiederholbarkeit der Bibliotheksdefinition nicht');
}

foreach ([
    'logisticsGroupNumberMap',
] as $functionName) {
    if (!str_contains($numbering, 'public static function '.$functionName.'(')) {
        throw new RuntimeException('Instanzbezogene Logistiklogik fehlt: '.$functionName);
    }
}

$context = file_get_contents($root.'/app/Services/OfferLogisticsContextService.php');
foreach (['groupSections', 'selectedChildIds'] as $method) {
    if (!str_contains($context, 'function '.$method.'(')) {
        throw new RuntimeException('Instanzbezogener Logistikkontext fehlt: '.$method);
    }
}

echo "offer logistics services repeatable test passed\n";
