<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$migration = file_get_contents($root.'/_database/migrations/260_offer_logistics_services_repeatable.sql');
$actionService = file_get_contents($root.'/app/Services/OfferBlockActionService.php');
$legacy = file_get_contents($root.'/public/index.php');

foreach ([$migration, $actionService, $legacy] as $source) {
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
    'offer_logistics_group_sections',
    'offer_logistics_group_selected_child_ids',
    'offer_logistics_group_admin_number_map',
] as $functionName) {
    if (!str_contains($legacy, 'function '.$functionName.'(')) {
        throw new RuntimeException('Instanzbezogene Logistiklogik fehlt: '.$functionName);
    }
}

echo "offer logistics services repeatable test passed\n";
