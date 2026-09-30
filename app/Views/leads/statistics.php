<?php
use App\Admin\Ui;
use App\Services\LeadCatalogService;

$listUrl = '/system/leads'.($tenant !== null ? '?tenant='.(int)$tenant : '');
$reportUrl = '/system/leads/statistics'.($tenant !== null ? '?tenant='.(int)$tenant : '');
page_back_action($listUrl, 'Zur Leadübersicht');
page_start('Lead-Auswertung', 'Nach Lead-Datum und verantwortlichem Mitarbeiter');
$number = static fn(int $value): string => number_format($value, 0, ',', '.');
$typeLabel = static fn(string $code): string => $code === 'unknown' ? 'Ohne Lead-Art' : LeadCatalogService::typeLabel($code);
$countLink = static function (int $count, ?int $employee = null, ?string $type = null, string $employeeName = 'Alle Mitarbeiter', bool $inline = false) use ($report, $tenant, $typeLabel, $number): string {
    $query = array_filter(['from'=>$report['period']['from'], 'to'=>$report['period']['to'], 'tenant'=>$tenant, 'employee'=>$employee, 'type'=>$type], static fn($value): bool => $value !== null);
    $label = 'Unternehmen: '.$employeeName.' · '.($type === null ? 'Alle Lead-Arten' : $typeLabel($type)).' · '.$number($count).' Leads';
    return '<a class="uk-link-text uk-display-block uk-padding-small'.($count === 0 ? ' uk-text-muted' : '').'" href="'.e('/system/leads/statistics/companies?'.http_build_query($query)).'" aria-label="'.e($label).'" title="'.e($label).'"><u'.($inline ? ' class="uk-padding-small uk-padding-remove-vertical"' : '').'>'.$number($count).'</u></a>';
};
?>
<div class="wc-stack wc-stack--vertical">
    <div class="wc-filter-surface">
        <form method="get" action="/system/leads/statistics" class="wc-form-grid uk-width-1-1 uk-margin-remove">
            <?php if ($tenant !== null): ?><input type="hidden" name="tenant" value="<?= (int)$tenant ?>"><?php endif; ?>
            <div class="wc-form-grid__third"><div class="wc-field">
                <label class="wc-field__label" for="lead-statistics-from">Von</label>
                <input class="wc-input" type="date" id="lead-statistics-from" name="from" value="<?= e($filters['from']) ?>" min="1000-01-01" max="9999-12-30" required>
            </div></div>
            <div class="wc-form-grid__third"><div class="wc-field">
                <label class="wc-field__label" for="lead-statistics-to">Bis einschließlich</label>
                <input class="wc-input" type="date" id="lead-statistics-to" name="to" value="<?= e($filters['to']) ?>" min="1000-01-01" max="9999-12-30" required>
            </div></div>
            <div class="wc-form-grid__third uk-flex uk-flex-bottom"><div class="wc-actions">
                <?= Ui::button('Auswerten', '', 'secondary', 'search', ['type'=>'submit']) ?>
                <?= Ui::button('Aktueller Monat', $reportUrl, 'ghost', 'calendar') ?>
            </div></div>
        </form>
    </div>
    <?php if ($error !== ''): ?>
        <?= Ui::alert($error, 'danger', 'Zeitraum prüfen') ?>
    <?php elseif ($report !== null): ?>
        <section class="wc-card uk-padding-small" aria-labelledby="lead-statistics-total">
            <div class="wc-stack uk-flex-between">
                <h2 class="wc-card__title" id="lead-statistics-total"><?= $number($report['total']) ?> Leads gesamt</h2>
                <span class="wc-card__subtitle"><?= e(date('d.m.Y', strtotime($report['period']['from']))) ?> – <?= e(date('d.m.Y', strtotime($report['period']['to']))) ?></span>
            </div>
            <p class="wc-card__subtitle">Terminbeginn, ersatzweise Erstellungsdatum · Alle Status · Ohne gelöschte Leads</p>
            <?php if ($tenant !== null): ?><p class="wc-card__subtitle">Für Sie sichtbare Leads im aktiven Mandanten</p><?php endif; ?>
        </section>
        <?php if ($report['total'] === 0): ?>
            <?= Ui::emptyState('Keine Leads im Zeitraum', 'Für diesen Zeitraum sind keine auswertbaren Leads vorhanden.', 'comments') ?>
        <?php else: ?>
            <div class="uk-grid uk-grid-small" uk-grid>
            <div class="uk-width-1-1">
            <section class="wc-card uk-padding-remove" aria-labelledby="lead-statistics-types">
                <div class="wc-table-heading"><h2 class="wc-table-heading__title uk-text-bold" id="lead-statistics-types">Nach Lead-Art</h2></div>
                <div class="wc-table-wrap uk-visible@m"><table class="uk-table wc-table">
                    <thead><tr><th scope="col" class="uk-text-left uk-width-1-2">Lead-Art</th><th scope="col" class="uk-text-right uk-width-1-4">Anzahl</th><th scope="col" class="uk-text-right uk-width-1-4">Anteil</th></tr></thead>
                    <tbody><?php foreach ($report['types'] as $code=>$count): ?><tr>
                        <td data-label="Lead-Art"><?= e($typeLabel($code)) ?></td>
                        <td class="uk-padding-remove uk-text-right uk-text-bold" data-label="Anzahl"><?= $countLink($count, null, $code) ?></td>
                        <td class="uk-text-right" data-label="Anteil"><?= number_format($count / $report['total'] * 100, 1, ',', '.') ?> %</td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
                <ul class="uk-list uk-list-divider uk-margin-remove uk-padding-small uk-hidden@m" aria-label="Lead-Arten">
                    <?php foreach ($report['types'] as $code=>$count): ?><li>
                        <div class="wc-stack uk-flex-between">
                            <span><?= e($typeLabel($code)) ?></span>
                            <span class="wc-stack"><strong><?= $countLink($count, null, $code, 'Alle Mitarbeiter', true) ?></strong><span><?= number_format($count / $report['total'] * 100, 1, ',', '.') ?> %</span></span>
                        </div>
                    </li><?php endforeach; ?>
                </ul>
            </section>
            </div>
            <div class="uk-width-1-1">
            <section class="wc-card uk-padding-remove" aria-labelledby="lead-statistics-employees">
                <div class="wc-table-heading"><h2 class="wc-table-heading__title uk-text-bold" id="lead-statistics-employees">Je Mitarbeiter</h2></div>
                <div class="wc-table-wrap uk-visible@l" tabindex="0" role="region" aria-label="Lead-Anzahl je Mitarbeiter und Lead-Art">
                    <table class="uk-table wc-table" aria-labelledby="lead-statistics-employees">
                        <thead><tr>
                            <th scope="col" class="uk-text-left uk-width-1-5">Mitarbeiter</th>
                            <?php foreach ($report['types'] as $code=>$count): ?><th scope="col" class="uk-text-right"><?= e($typeLabel($code)) ?></th><?php endforeach; ?>
                            <th scope="col" class="uk-text-right">Gesamt</th>
                        </tr></thead>
                        <tbody><?php foreach ($report['employees'] as $employee): ?><tr>
                            <td class="uk-text-bold uk-text-break"><?= e($employee['name']) ?></td>
                            <?php foreach ($report['types'] as $code=>$count): ?><td class="uk-padding-remove uk-text-right"><?= $countLink($employee['types'][$code] ?? 0, (int)$employee['id'], $code, $employee['name']) ?></td><?php endforeach; ?>
                            <td class="uk-padding-remove uk-text-right uk-text-bold"><?= $countLink($employee['total'], (int)$employee['id'], null, $employee['name']) ?></td>
                        </tr><?php endforeach; ?>
                        <tfoot><tr>
                            <td class="uk-text-bold">Gesamt</td>
                            <?php foreach ($report['types'] as $code=>$count): ?><td class="uk-padding-remove uk-text-right uk-text-bold"><?= $countLink($count, null, $code) ?></td><?php endforeach; ?>
                            <td class="uk-padding-remove uk-text-right uk-text-bold"><?= $countLink($report['total']) ?></td>
                        </tr></tfoot>
                    </table>
                </div>
                <div class="uk-hidden@l">
                    <?php foreach ($report['employees'] as $employeeIndex=>$employee): ?>
                        <div class="wc-table-heading">
                            <h3 class="wc-table-heading__title uk-text-bold uk-text-break" id="lead-statistics-person-<?= (int)$employeeIndex ?>"><?= e($employee['name']) ?></h3>
                            <div class="wc-stack"><strong><?= $countLink($employee['total'], (int)$employee['id'], null, $employee['name'], true) ?></strong><span>Leads</span></div>
                        </div>
                        <div class="wc-table-wrap"><table class="uk-table wc-table" aria-labelledby="lead-statistics-person-<?= (int)$employeeIndex ?>">
                            <thead><tr><th scope="col" class="uk-text-left">Lead-Art</th><th scope="col" class="uk-text-right">Anzahl</th></tr></thead>
                            <tbody><?php foreach ($report['types'] as $code=>$count): ?><tr>
                                <td><?= e($typeLabel($code)) ?></td>
                                <td class="uk-padding-remove uk-text-right"><?= $countLink($employee['types'][$code] ?? 0, (int)$employee['id'], $code, $employee['name']) ?></td>
                            </tr><?php endforeach; ?></tbody>
                            <tfoot><tr><td class="uk-text-bold">Gesamt</td><td class="uk-padding-remove uk-text-right uk-text-bold"><?= $countLink($employee['total'], (int)$employee['id'], null, $employee['name']) ?></td></tr></tfoot>
                        </table></div>
                    <?php endforeach; ?>
                </div>
            </section>
            </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php page_end(); ?>
