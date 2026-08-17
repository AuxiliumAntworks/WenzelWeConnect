<?php
declare(strict_types=1);

$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/TenderController.php');
$public=(string)file_get_contents(__DIR__.'/../public/index.php');

foreach([
    'function wenzel_tender_form_status_context',
    '$options = wenzel_tender_statuses();',
    "isset(\$options['draft']) ? 'draft' :",
    "\$options[\$current] = \$all[\$current].' (inaktiv)'",
    "wenzel_tender_options_html(\$statusContext['options'],\$statusContext['selected'])",
    'Entspricht der aktiven Statusliste unter Einstellungen.',
] as $needle){
    if(!str_contains($public,$needle)){
        throw new RuntimeException('Statusauswahl im Ausschreibungsformular ist nicht konsistent: '.$needle);
    }
}

foreach([
    '$statusOptions = \\wenzel_tender_statuses();',
    'if (!isset($statusOptions[$status]))',
    'if (!isset($statusOptions[$status]) && $status !== $currentStatus)',
    "':status'=>\$status",
] as $needle){
    if(!str_contains($controller,$needle)){
        throw new RuntimeException('Statusvalidierung beim Speichern fehlt: '.$needle);
    }
}

echo "tender status form consistency test passed\n";

