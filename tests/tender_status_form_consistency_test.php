<?php
declare(strict_types=1);

$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/TenderController.php');
$public=(string)file_get_contents(__DIR__.'/../public/index.php');
$layout=(string)file_get_contents(__DIR__.'/../app/Admin/Layout.php');
$settingsController=(string)file_get_contents(__DIR__.'/../app/Http/Controller/OfferSettingsController.php');

foreach([
    'INSERT IGNORE INTO tender_statuses',
    "if (!isset(\$configured[\$code]))",
    "\$rows[] = ['code'=>\$code,'name'=>\$status['name']",
    'function wenzel_tender_form_status_context',
    '$active = wenzel_tender_statuses();',
    '$options = wenzel_tender_statuses(false);',
    "isset(\$options['draft']) ? 'draft' :",
    "\$options[\$code] = \$label.' (inaktiv)'",
    "wenzel_tender_options_html(\$statusContext['options'],\$statusContext['selected'])",
    'Enthält alle Werte der Statusliste; deaktivierte Stati sind gekennzeichnet.',
] as $needle){
    if(!str_contains($public,$needle)){
        throw new RuntimeException('Statusauswahl im Ausschreibungsformular ist nicht konsistent: '.$needle);
    }
}

foreach([
    '$statusOptions = \\wenzel_tender_statuses(false);',
    "isset(\\wenzel_tender_statuses(false)[\$status])",
    "'statuses' => \\wenzel_tender_statuses(false)",
    'if (!isset($statusOptions[$status]))',
    'if (!isset($statusOptions[$status]) && $status !== $currentStatus)',
    "':status'=>\$status",
] as $needle){
    if(!str_contains($controller,$needle)){
        throw new RuntimeException('Statusvalidierung beim Speichern fehlt: '.$needle);
    }
}

foreach ([
    [$layout, "['/admin/settings/tender-statuses', 'Ausschreibungsstati'"],
    [$settingsController, "['/admin/settings/tender-statuses','Ausschreibungsstati'"],
] as [$settingsNavigation, $needle]) {
    if (!str_contains($settingsNavigation, $needle)) {
        throw new RuntimeException('Ausschreibungsstati fehlen im Einstellungsmenü.');
    }
}

echo "tender status form consistency test passed\n";
