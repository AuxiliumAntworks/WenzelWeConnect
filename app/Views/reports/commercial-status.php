<?php
declare(strict_types=1);
$scopeLabel = 'Alle Kunden';
foreach ($salesOptions as $person) {
    if ((string)$person['id'] === $selection['sales_contact_id']) { $scopeLabel = 'Kunden von '.\App\Services\PersonNameService::admin($person); }
}
\page_start($config['title'], 'Status und Zeitraum · '.$scopeLabel);
$number = static fn(int $value): string => number_format($value, 0, ',', '.');
$path = '/system/'.$kind.'/analysis';
?>
<link rel="stylesheet" href="/assets/admin/commercial-status-analysis.css?v=4">
<div class="w-actionbar">
    <div><h2 class="w-card-title"><?= \e($config['title']) ?></h2><p class="w-card-subtitle"><?= \e($scopeLabel) ?> · aktueller Status</p></div>
    <div class="w-actions"><?php if ($kind === 'offers'): ?><a class="uk-button uk-button-default" href="/system/offers/statistik">Angebote nach Typ</a><?php endif; ?><a class="uk-button uk-button-default" href="<?= $kind === 'offers' ? '/system/offers?scope=all' : '/system/tenders?status=_all' ?>"><span uk-icon="arrow-left"></span> Zurück zur Übersicht</a></div>
</div>
<?php if ($error !== ''): ?><div class="uk-alert uk-alert-danger" role="alert"><?= \e($error) ?></div><?php endif; ?>
<form method="get" action="<?= $path ?>" class="uk-card uk-card-default uk-card-body w-card wc-status-analysis-filter">
    <div><label for="analysisSales">Kunden / Kundenbetreuer</label><select class="uk-select" id="analysisSales" name="sales_contact_id"><option value="">Alle Kunden</option><?php foreach ($salesOptions as $person): ?><option value="<?= (int)$person['id'] ?>"<?= (string)$person['id'] === $selection['sales_contact_id'] ? ' selected' : '' ?>><?= \e(\App\Services\PersonNameService::admin($person).(!(int)$person['is_active'] ? ' (inaktiv)' : '')) ?></option><?php endforeach; ?></select></div>
    <div><label for="analysisFrom">Von</label><input class="uk-input" id="analysisFrom" name="from" type="date" value="<?= \e($selection['from']) ?>" required></div>
    <div><label for="analysisTo">Bis einschließlich</label><input class="uk-input" id="analysisTo" name="to" type="date" value="<?= \e($selection['to']) ?>" required></div>
    <div><label for="analysisBasis">Datumsgrundlage</label><select class="uk-select" id="analysisBasis" name="date_basis"><?php foreach ($config['dates'] as $key=>$label): ?><option value="<?= \e($key) ?>"<?= $selection['date_basis'] === $key ? ' selected' : '' ?>><?= \e($label) ?></option><?php endforeach; ?></select></div>
    <?php if ($kind === 'tenders'): ?><div><label for="analysisCategory">Kategorie</label><select class="uk-select" id="analysisCategory" name="category_code"><?php foreach ([''=>'Alle Kategorien'] + \App\Services\TenderCategoryService::labels() + ['_none'=>'Ohne Kategorie'] as $key=>$label): ?><option value="<?= \e($key) ?>"<?= $selection['category_code'] === $key ? ' selected' : '' ?>><?= \e($label) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="w-actions"><button class="uk-button w-primary" type="submit">Auswerten</button><a class="uk-button uk-button-default" href="<?= $path ?>">Zurücksetzen</a></div>
</form>
<p class="w-muted">Die Kundenbetreuer-Auswahl bezieht sich auf die aktuelle Zuordnung im Kundenstamm. Gezählt werden alle <?= \e($config['noun']) ?> der zugehörigen Kunden im Zeitraum.</p>
<p class="w-muted">Gezählt werden <?= \e($config['noun']) ?> mit <?= \e($config['dates'][$selection['date_basis']]) ?> im gewählten Zeitraum, jeweils einmal nach ihrem aktuellen Status. Der Zeitpunkt der Annahme oder Ablehnung ist dafür nicht maßgeblich.<?= $kind === 'offers' ? ' Angebote im Papierkorb sind ausgeschlossen.' : ' Gewonnene Ausschreibungen sind enthalten.' ?></p>
<?php if ($report !== null):
    $activeLabels = array_filter($report['labels'], static fn(string $key): bool => ($report['counts'][$key] ?? 0) > 0, ARRAY_FILTER_USE_KEY);
?>
<?php if ($report['missing_date'] > 0): ?><div class="uk-alert uk-alert-warning" role="status"><?= $number($report['missing_date']) ?> <?= \e($config['noun']) ?> <?= $selection['sales_contact_id'] !== '' ? 'bei den ausgewählten Kunden' : 'im Gesamtbestand' ?> haben kein gültiges Datum für „<?= \e($config['dates'][$selection['date_basis']]) ?>“ und sind keinem Zeitraum zugeordnet.</div><?php endif; ?>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
    <h2 class="w-card-title">Statusübersicht</h2>
    <p><strong data-analysis-total><?= $number($report['total']) ?></strong> <?= \e($config['noun']) ?> im Zeitraum · <?= $number(count($report['customers'])) ?> Kunden</p>
    <?php if (!$report['total']): ?><p class="w-empty">Keine <?= \e($config['noun']) ?> im gewählten Zeitraum.</p><?php endif; ?>
    <div class="wc-status-analysis-summary">
    <?php foreach ($report['labels'] as $key=>$label): $count = $report['counts'][$key] ?? 0; ?>
        <div class="wc-status-analysis-stat"><span><?= \e($label) ?></span><strong><?= $number($count) ?></strong><span class="w-small w-muted"><?= number_format($report['total'] ? 100 * $count / $report['total'] : 0, 1, ',', '.') ?> %</span><progress value="<?= $count ?>" max="<?= max(1, $report['total']) ?>" aria-label="<?= \e($label.': '.$number($count)) ?>"></progress></div>
    <?php endforeach; ?>
    </div>
</section>
<?php if ($report['total'] > 0): foreach (['months'=>'Nach Monat', 'customers'=>'Nach Kunde'] as $group=>$heading): ?>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
    <h2 class="w-card-title"><?= $heading ?></h2>
    <?php if ($group === 'months'): ?><p class="w-small w-muted">Monate ohne <?= \e($config['noun']) ?> werden ausgelassen.</p><?php endif; ?>
    <div class="wc-status-analysis-table wc-status-analysis-compact wc-status-analysis-<?= \e($group) ?>" tabindex="0" role="region" aria-label="<?= $heading ?>">
    <table class="uk-table uk-table-small uk-table-divider"><caption class="uk-hidden-visually"><?= $heading ?> und aktuellem Status</caption><thead><tr><th><?= $group === 'months' ? 'Monat' : 'Kunde' ?></th><th scope="col" class="uk-text-right"><span class="wc-status-analysis-column-label">Gesamt</span></th><?php foreach ($activeLabels as $label): ?><th scope="col" class="uk-text-right"><span class="wc-status-analysis-column-label"><?= \e($label) ?></span></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($report[$group] as $row): ?><tr><th scope="row"><?php if ($group === 'customers' && $row['id'] > 0 && \App\Auth\Auth::can('customers.view')): ?><a href="/system/customers/show?id=<?= (int)$row['id'] ?>"><?= \e($row['label']) ?></a><?php else: ?><?= \e($row['label']) ?><?php endif; ?></th><td class="uk-text-right"><span class="wc-status-analysis-cell-label" aria-hidden="true">Gesamt</span><strong><?= $number($row['total']) ?></strong></td><?php foreach ($activeLabels as $key=>$label): ?><td class="uk-text-right"><span class="wc-status-analysis-cell-label" aria-hidden="true"><?= \e($label) ?></span><span><?= $number($row['counts'][$key] ?? 0) ?></span></td><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php endforeach; endif;
if ($kind === 'tenders') { require __DIR__.'/tender-categories.php'; }
endif;
\page_end();
