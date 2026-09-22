<?php
declare(strict_types=1);

$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/TenderController.php').file_get_contents(__DIR__.'/../app/Services/TenderWriteService.php');
$schema=(string)file_get_contents(__DIR__.'/../app/Services/TenderSchemaService.php');
$catalog=(string)file_get_contents(__DIR__.'/../app/Services/TenderCatalogService.php');
$renderer=(string)file_get_contents(__DIR__.'/../app/Views/TenderRenderer.php');
$module=$schema.$catalog.$renderer;
$layout=(string)file_get_contents(__DIR__.'/../app/Admin/Layout.php');
$settingsController=(string)file_get_contents(__DIR__.'/../app/Http/Controller/OfferSettingsController.php');

foreach([
    'INSERT IGNORE INTO tender_statuses',
    "if (!isset(\$configured[\$code]))",
    "\$rows[] = ['code'=>\$code,'name'=>\$status['name']",
    'public static function formStatusContext',
    '$active = \App\Services\TenderCatalogService::statuses();',
    '$options = \App\Services\TenderCatalogService::statuses(false);',
    "isset(\$options['draft']) ? 'draft' :",
    "\$options[\$code] = \$label.' (inaktiv)'",
    "\\App\\Views\\TenderRenderer::optionsHtml(\$statusContext['options'],\$statusContext['selected'])",
    'Enthält alle Werte der Statusliste; deaktivierte Stati sind gekennzeichnet.',
] as $needle){
    if(!str_contains($module,$needle)){
        throw new RuntimeException('Statusauswahl im Ausschreibungsformular ist nicht konsistent: '.$needle);
    }
}

foreach([
    '$statusOptions = \\App\\Services\\TenderCatalogService::statuses(false);',
    '$status !== \'_all\' && !isset($statusOptions[$status])',
    "'statuses' => \$statusOptions",
    'if (!isset($statusOptions[$status]))',
    'if (!isset($statusOptions[$status]) && $status !== $currentStatus)',
    "':status'=>\$status",
] as $needle){
    if(!str_contains($controller,$needle)){
        throw new RuntimeException('Statusvalidierung beim Speichern fehlt: '.$needle);
    }
}

foreach ([
    [$layout, "['/system/settings/tender-statuses', 'Ausschreibungsstati'"],
    [$settingsController, "['/system/settings/tender-statuses','Ausschreibungsstati'"],
] as [$settingsNavigation, $needle]) {
    if (!str_contains($settingsNavigation, $needle)) {
        throw new RuntimeException('Ausschreibungsstati fehlen im Einstellungsmenü.');
    }
}

echo "tender status form consistency test passed\n";
