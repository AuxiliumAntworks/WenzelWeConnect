<?php

declare(strict_types=1);

use App\Admin\Ui;
use App\Services\TranslogicaImportService;

/**
 * Ergebnis eines Translogica-Import-Laufs als eigene Seite (Nutzerauftrag 20.11.2026): Kopfdaten, Filter nach Ergebnis
 * (Muster der Kategorie-Buttons des Abgleichs), seitenweise Liste je TL-Nummer mit Aktionen, Hinweisen und Fehlern.
 *
 * @var ?array $run @var array<int,string> $tenants @var string $status @var array $page @var array<string,int> $counts
 */
$base = '/system/settings/translogica-sync';
$path = $base.'/import-run';
page_back_action($run !== null ? $base.'?tenant='.(int)$run['tenant_id'].'#tlSyncImport' : $base, 'Zurück zum Translogica-Abgleich');
if ($run === null) {
    page_start('Import-Lauf', 'Der Import-Lauf wurde nicht gefunden.', false, 'Einstellungen');
    echo '<div class="wc-section"><div class="wc-section__body"><p>Import-Lauf nicht gefunden.</p></div></div>';
    page_end();
    return;
}
$mode = (string)$run['mode'];
$summary = (array)($run['summary'] ?? []);
$runStatus = ['queued' => 'wartet', 'running' => 'läuft', 'completed' => 'abgeschlossen', 'failed' => 'fehlgeschlagen'];
$runBadge = ['queued' => 'neutral', 'running' => 'info', 'completed' => 'success', 'failed' => 'danger'];
$resultText = ['written' => 'geschrieben', 'planned' => 'geplant', 'unchanged' => 'unverändert', 'skipped' => 'übersprungen', 'error' => 'Fehler'];
$resultBadge = ['written' => 'success', 'planned' => 'info', 'unchanged' => 'neutral', 'skipped' => 'warning', 'error' => 'danger'];
$fieldLabels = ['name' => 'Name', 'name_addition' => 'Name 2', 'street' => 'Straße', 'zip' => 'PLZ', 'city' => 'Ort', 'country_code' => 'Land', 'uid_number' => 'UID',
    'tl_match_code' => 'Match-Code', 'is_billing' => 'Rechnungsadresse', 'internal_note' => 'Interne Notiz'];
$actionText = static function (array $action) use ($fieldLabels): string {
    return match ((string)($action['type'] ?? '')) {
        'customer_created' => 'Unternehmen angelegt: '.(string)($action['name'] ?? '').' ('.(string)($action['number'] ?? '').')',
        'branch_created' => 'Niederlassung angelegt: '.trim((string)($action['name'] ?? '').', '.(string)($action['city'] ?? ''), ', ').(!empty($action['billing']) ? ' (Rechnungsadresse)' : ''),
        'tl_number' => 'TL-Nummer '.(string)($action['number'] ?? '').(!empty($action['branch']) ? ' an der Niederlassung' : ' ergänzt'),
        'payment' => 'Zahlungsziel '.(int)($action['days'] ?? 0).' Tage netto'.((string)($action['discount'] ?? '') !== '' ? ', Skonto '.(string)$action['discount'] : ''),
        'branch_promoted' => 'Niederlassung wird Hauptadresse: '.trim((string)($action['name'] ?? '').', '.(string)($action['city'] ?? ''), ', '),
        'contact_created' => 'Ansprechpartner angelegt: '.(string)($action['name'] ?? ''),
        'contact_filled' => 'Ansprechpartner ergänzt: '.(string)($action['name'] ?? ''),
        'contact_difference' => 'Abweichung zur Prüfung beim Ansprechpartner '.(string)($action['name'] ?? '').': '.implode(', ', array_map('strval', (array)($action['fields'] ?? []))),
        'field' => ($fieldLabels[(string)($action['field'] ?? '')] ?? (string)($action['field'] ?? '')).': '.((string)($action['old'] ?? '') !== '' ? (string)$action['old'].' → ' : '').(string)($action['new'] ?? ''),
        default => (string)($action['label'] ?? $action['type'] ?? ''),
    };
};
$date = static fn(?string $value): string => $value ? date('d.m.Y H:i', strtotime($value) ?: time()) : '—';
$stageText = (string)$run['stage'] === 'single' ? 'TL-Nr. '.(string)$run['tl_customer_no'] : (TranslogicaImportService::STAGES[(string)$run['stage']] ?? (string)$run['stage']);
$query = static fn(array $changes): string => $path.'?'.http_build_query(array_filter(array_replace(['id' => (int)$run['id'], 'status' => $status], $changes), static fn($v) => $v !== '' && $v !== null));
page_start('Import-Lauf #'.(int)$run['id'], (TranslogicaImportService::MODES[$mode] ?? $mode).' · '.($tenants[(int)$run['tenant_id']] ?? 'Mandant '.(int)$run['tenant_id']).($mode === 'undo' ? ' · Rücknahme von Lauf #'.(int)$run['undo_of_run_id'] : ' · '.$stageText), false, 'Einstellungen');
$cssVersion = substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/translogica-sync.css'), 0, 12);
?>
<link rel="stylesheet" href="/assets/admin/translogica-sync.css?v=<?= e($cssVersion) ?>">
<section class="wc-section">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Lauf</h2></div></div>
    <div class="wc-section__body">
        <dl class="wc-tl-sync__facts">
            <dt>Status</dt><dd><?= Ui::badge($runStatus[(string)$run['status']] ?? (string)$run['status'], $runBadge[(string)$run['status']] ?? 'neutral') ?> <?= e((string)$run['message']) ?></dd>
            <dt>Gestartet</dt><dd><?= e($date($run['started_at'] ?: $run['created_at'])) ?><?= !empty($summary['duration_seconds']) ? ' · '.e(number_format((float)$summary['duration_seconds'], 1, ',', '')).' s' : '' ?></dd>
            <?php if ($run['row_limit'] !== null): ?><dt>Anzahl</dt><dd><?= (int)$run['row_limit'] ?></dd><?php endif; ?>
            <?php if ($mode !== 'undo' && isset($summary['counts'])): ?><dt>Unternehmen</dt><dd><?= (int)($summary['counts']['customers_created'] ?? 0) ?> neu angelegt · <?= (int)($summary['counts']['customers_updated'] ?? 0) ?> ergänzt</dd><?php endif; ?>
            <?php if ((string)($run['error_text'] ?? '') !== ''): ?><dt>Fehler</dt><dd class="uk-text-danger"><?= e((string)$run['error_text']) ?></dd><?php endif; ?>
        </dl>
    </div>
</section>

<?php if ($mode === 'undo'): ?>
<section class="wc-section wc-tl-sync__report">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Hinweise</h2></div></div>
    <div class="wc-section__body">
        <?php if (($summary['notes'] ?? []) === []): ?><p>Alle Zeilen wurden zurückgenommen.</p><?php endif; ?>
        <ul class="wc-tl-sync__diff"><?php foreach ((array)($summary['notes'] ?? []) as $note): ?><li><?= e((string)$note) ?></li><?php endforeach; ?></ul>
    </div>
</section>
<?php else: ?>
<div class="wc-filter-surface wc-tl-sync__filter">
    <div class="wc-tl-sync__categories" role="group" aria-label="Ergebnis">
        <a class="wc-button <?= $status === '' ? 'wc-button--primary' : 'wc-button--secondary' ?>" href="<?= e($query(['status' => '', 'page' => null])) ?>"<?= $status === '' ? ' aria-current="page"' : '' ?>>Alle <?= array_sum($counts) ?></a>
        <?php foreach ($resultText as $key => $label): if (empty($counts[$key])) continue; ?>
            <a class="wc-button <?= $status === $key ? 'wc-button--primary' : 'wc-button--secondary' ?>" href="<?= e($query(['status' => $key, 'page' => null])) ?>"<?= $status === $key ? ' aria-current="page"' : '' ?>><?= e(ucfirst($label)) ?> <?= (int)$counts[$key] ?></a>
        <?php endforeach; ?>
    </div>
</div>

<?= \App\Views\PaginationRenderer::render(array_filter(['id' => (int)$run['id'], 'status' => $status], static fn($v) => $v !== '' && $v !== 0), $path, ['total' => $page['total'], 'per_page' => $page['per_page'], 'page' => $page['page'], 'pages' => $page['pages'], 'offset' => $page['offset'], 'allowed' => [50, 100, 250]]) ?>

<div class="wc-table-wrap">
    <table class="wc-table wc-table--responsive wc-tl-sync__items">
        <thead><tr><th scope="col">Unternehmen / TL-Nr.</th><th scope="col">Ergebnis</th><th scope="col">Änderungen und Hinweise</th></tr></thead>
        <tbody>
        <?php if ($page['rows'] === []): ?><tr><td colspan="3">Keine Einträge für diese Auswahl.</td></tr><?php endif; ?>
        <?php foreach ($page['rows'] as $item): ?>
            <tr>
                <td data-label="Unternehmen / TL-Nr."><?= e((string)($item['name'] ?? '')) ?><div class="w-small">TL-Nr. <?= e((string)$item['tl_no']) ?><?php if (!empty($item['customer_id']) && $mode === 'import' && in_array((string)$item['status'], ['written', 'unchanged'], true)): ?> · <a href="<?= e('/system/customers/show?id='.(int)$item['customer_id']) ?>" target="_blank" rel="noopener">Unternehmen öffnen</a><?php endif; ?></div></td>
                <td data-label="Ergebnis"><?= Ui::badge($resultText[(string)$item['status']] ?? (string)$item['status'], $resultBadge[(string)$item['status']] ?? 'neutral') ?></td>
                <td data-label="Änderungen und Hinweise">
                    <?php if ((string)($item['message'] ?? '') !== ''): ?><div class="w-small<?= $item['status'] === 'error' ? ' uk-text-danger' : '' ?>"><?= e((string)$item['message']) ?></div><?php endif; ?>
                    <?php if (!empty($item['actions'])): ?><ul class="wc-tl-sync__diff"><?php foreach ((array)$item['actions'] as $action): ?><li><?= e($actionText((array)$action)) ?></li><?php endforeach; ?></ul><?php endif; ?>
                    <?php foreach ((array)($item['notes'] ?? []) as $note): ?><div class="w-small w-muted"><?= e((string)$note) ?></div><?php endforeach; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php page_end(); ?>
