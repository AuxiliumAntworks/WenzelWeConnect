<?php
use App\Admin\Ui;
use App\Services\LeadCatalogService;

$period = $report['period'] ?? $filters;
$backQuery = array_filter(['from'=>$period['from'], 'to'=>$period['to'], 'tenant'=>$tenant], static fn($value): bool => $value !== null);
page_back_action('/system/leads/statistics?'.http_build_query($backQuery), 'Zur Auswertung');
page_start('Unternehmen zur Lead-Auswertung', $report === null ? 'Auswahl prüfen' : $report['employee_label'].' · '.($report['type'] === null ? 'Alle Lead-Arten' : ($report['type'] === 'unknown' ? 'Ohne Lead-Art' : LeadCatalogService::typeLabel($report['type']))));
$number = static fn(int $value): string => number_format($value, 0, ',', '.');
?>
<div class="wc-stack wc-stack--vertical">
<?php if ($error !== ''): ?>
    <?= Ui::alert($error, 'danger', 'Auswahl prüfen') ?>
<?php elseif ($report !== null): ?>
    <section class="wc-card uk-padding-small" aria-label="Auswahl">
        <div class="wc-stack uk-flex-between">
            <strong><?= $number($report['company_count']) ?> Unternehmen · <?= $number($report['total']) ?> Leads</strong>
            <span class="wc-card__subtitle"><?= e(date('d.m.Y', strtotime($period['from']))) ?> – <?= e(date('d.m.Y', strtotime($period['to']))) ?></span>
        </div>
        <p class="wc-card__subtitle">Terminbeginn, ersatzweise Erstellungsdatum · Alle Status · Ohne gelöschte Leads</p>
        <?php if ($tenant !== null): ?><p class="wc-card__subtitle">Für Sie sichtbare Leads im aktiven Mandanten</p><?php endif; ?>
    </section>
    <?php if (!$report['rows']): ?>
        <?= Ui::emptyState('Keine Unternehmen gefunden', 'Für diese Auswahl sind im Zeitraum keine passenden Leads vorhanden.', 'users') ?>
    <?php else: ?>
        <section class="wc-card uk-padding-remove" aria-labelledby="lead-statistics-companies">
            <div class="wc-table-heading"><h2 class="wc-table-heading__title uk-text-bold" id="lead-statistics-companies">Betroffene Unternehmen</h2></div>
            <div class="wc-table-wrap"><table class="uk-table wc-table wc-table--responsive">
                <thead><tr><th scope="col" class="uk-text-left uk-width-2-5">Unternehmen</th><th scope="col" class="uk-text-right uk-width-1-5">Passende Leads</th><th scope="col" class="uk-text-left uk-width-1-5">Letztes Lead-Datum</th><th scope="col" class="uk-text-right uk-width-1-5">Details</th></tr></thead>
                <tbody><?php foreach ($report['rows'] as $company): ?>
                    <?php $href = '/system/customers/show?'.http_build_query(array_filter(['id'=>$company['customer_id'], 'tenant'=>$tenant], static fn($value): bool => $value !== null)); ?>
                    <tr data-row-link="<?= e($href) ?>">
                        <td data-label="Unternehmen"><strong><?= e($company['customer_name']) ?></strong><div class="wc-field__help"><?= e($company['main_customer_number'] ?? '') ?></div></td>
                        <td data-label="Passende Leads" class="uk-text-right uk-text-bold"><?= $number($company['lead_count']) ?></td>
                        <td data-label="Letztes Lead-Datum"><?= e(date('d.m.Y H:i', strtotime($company['last_at']))) ?></td>
                        <td data-label="Details" class="uk-text-right"><?= Ui::button('Details', $href, 'secondary', 'arrow-right', ['aria-label'=>'Unternehmen öffnen: '.$company['customer_name']]) ?></td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
        </section>
    <?php endif; ?>
<?php endif; ?>
</div>
<?php page_end(); ?>
