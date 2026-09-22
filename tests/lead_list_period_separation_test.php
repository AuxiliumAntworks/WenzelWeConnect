<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root.'/app/Views/leads/index.php');
$periodService = (string) file_get_contents($root.'/app/Services/LeadListPeriodService.php');
$css = (string) file_get_contents($root.'/public/assets/admin/leads.css');
$ui = (string) file_get_contents($root.'/app/Admin/Ui.php');

foreach ([
    "'future' => ['label' => 'Zukünftig'",
    "'current' => ['label' => 'Aktuell / heute'",
    "'past' => ['label' => 'Vergangen'",
    'w-lead-period-jumps',
    "'#lead-period-'.\$periodKey",
    'id="lead-period-<?= e($leadPeriod) ?>"',
    'w-lead-period-divider',
    'w-lead-period-row',
    'Datum / Wiedervorlage',
    'w-lead-follow-up-label',
    'w-lead-list-actions__primary',
    "Ui::button('Details', '/system/leads/show?id='.(int)\$row['id'], 'main-action'",
    'w-lead-list-actions__secondary',
    "'Überfällige Wiedervorlage'",
] as $needle) {
    if (!str_contains($view, $needle)) {
        fwrite(STDERR, "Missing lead period separation invariant: {$needle}\n");
        exit(1);
    }
}

if (!str_contains($periodService, "new DateTimeZone('Europe/Vienna')")
    || !str_contains($periodService, "->modify('+1 day')")
    || !str_contains($view, 'LeadListPeriodService::prepare($rows)')) {
    fwrite(STDERR, "Lead periods must use the shared grouping service and Vienna calendar days.\n");
    exit(1);
}

foreach (['.w-lead-period-jumps', '.w-lead-period-divider', '.w-lead-period-divider.is-current', '.w-lead-follow-up-label', '.w-lead-period-row.is-follow-up-overdue', '.w-lead-list-actions', '.w-lead-list-actions__secondary'] as $needle) {
    if (!str_contains($css, $needle)) {
        fwrite(STDERR, "Missing lead period styling: {$needle}\n");
        exit(1);
    }
}

if (str_contains($css, '.w-lead-period-overview')) {
    fwrite(STDERR, "Lead period navigation must not introduce a separate card or color system.\n");
    exit(1);
}

if (!str_contains($view, '/assets/admin/leads.css?v=16')) {
    fwrite(STDERR, "Lead list stylesheet cache version was not raised.\n");
    exit(1);
}

if (!str_contains($ui, "['primary', 'main-action', 'secondary', 'danger', 'ghost']")) {
    fwrite(STDERR, "UI button helper must support the main-action variant.\n");
    exit(1);
}

echo "lead_list_period_separation_test: ok\n";
