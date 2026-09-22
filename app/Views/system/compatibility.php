<?php

declare(strict_types=1);

page_start('Kompatibilitätsprüfung', 'Zentrale, nur lesende Prüfung der Laufzeit, Pakete, Datenbank und Kernkomponenten.');

$counts = (array)($report['counts'] ?? []);
$overall = (string)($report['overall'] ?? 'error');
$overallLabel = match ($overall) {
    'ok'=>'Vollständig kompatibel',
    'warning'=>'Kompatibel mit Hinweisen',
    default=>'Handlungsbedarf',
};
$overallClass = match ($overall) {
    'ok'=>'uk-alert-success',
    'warning'=>'uk-alert-warning',
    default=>'uk-alert-danger',
};
$statusLabels = ['ok'=>'OK', 'warning'=>'Warnung', 'error'=>'Fehler', 'info'=>'Info'];
$statusClasses = ['ok'=>'uk-label-success', 'warning'=>'uk-label-warning', 'error'=>'uk-label-danger', 'info'=>''];
$statusIcons = ['ok'=>'check', 'warning'=>'warning', 'error'=>'ban', 'info'=>'info'];

echo '<div class="'.$overallClass.'" uk-alert><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:14px"><div><strong>'.$overallLabel.'</strong><br><span class="w-small">Geprüft am '.e((string)($report['checked_at'] ?? '')).' · PHP '.e((string)($report['php_version'] ?? '')).' · '.e((string)($report['sapi'] ?? '')).'</span></div><a class="uk-button uk-button-default" href="/system/system/compatibility"><span uk-icon="refresh"></span> Neu prüfen</a></div></div>';

echo '<div class="uk-grid-small uk-child-width-1-4@m uk-child-width-1-2@s" uk-grid>';
foreach ([
    ['Erfolgreich',(int)($counts['ok'] ?? 0),'check','#31570f'],
    ['Warnungen',(int)($counts['warning'] ?? 0),'warning','#9a6700'],
    ['Fehler',(int)($counts['error'] ?? 0),'ban','#b42318'],
    ['Informationen',(int)($counts['info'] ?? 0),'info','#344054'],
] as $card) {
    echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="uk-flex uk-flex-middle" style="gap:12px"><span uk-icon="'.e($card[2]).'" style="color:'.e($card[3]).'"></span><div><div class="w-kpi-label">'.e($card[0]).'</div><div class="w-card-title">'.(int)$card[1].'</div></div></div></div></div>';
}
echo '</div>';

$grouped = [];
foreach ((array)($report['checks'] ?? []) as $check) {
    $grouped[(string)($check['category'] ?? 'Weitere Prüfungen')][] = $check;
}
foreach ($grouped as $category => $checks) {
    echo '<section class="uk-card uk-card-default w-card w-table-card uk-margin-large-top">';
    echo '<div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h2 class="w-card-title uk-margin-remove">'.e($category).'</h2><div class="w-card-subtitle">'.count($checks).' Prüfpunkt'.(count($checks) === 1 ? '' : 'e').'</div></div></div></div>';
    echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-middle uk-table-small"><thead><tr><th style="width:25%">Komponente</th><th style="width:120px">Status</th><th>Ergebnis</th></tr></thead><tbody>';
    foreach ($checks as $check) {
        $status = (string)($check['status'] ?? 'info');
        $details = trim((string)($check['details'] ?? ''));
        echo '<tr><td><strong>'.e((string)($check['name'] ?? '')).'</strong></td><td><span class="uk-label '.e($statusClasses[$status] ?? '').'"><span uk-icon="icon:'.e($statusIcons[$status] ?? 'info').'; ratio:.7"></span> '.e($statusLabels[$status] ?? 'Info').'</span></td><td><div>'.e((string)($check['summary'] ?? '')).'</div>'.($details !== '' ? '<div class="w-small w-muted uk-margin-small-top" style="white-space:pre-wrap">'.e($details).'</div>' : '').'</td></tr>';
    }
    echo '</tbody></table></div></section>';
}

echo '<div class="uk-alert-primary uk-margin-large-top" uk-alert><strong>Hinweis:</strong> Die Prüfung verändert keine Einstellungen oder Geschäftsdaten. Bei Installationen mit Migrationsprotokoll werden ausstehende Migrationen nur angezeigt und nicht automatisch ausgeführt. Bei älteren Installationen wird die Kompatibilität direkt anhand der benötigten Tabellen und Spalten beurteilt. Die Aktualitätsprüfung fragt ausschließlich öffentliche Release-Informationen ab; verfügbare Updates sind Hinweise und keine Kompatibilitätsfehler.</div>';

page_end();
