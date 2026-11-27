<?php

declare(strict_types=1);

use App\Admin\Ui;
use App\Services\TranslogicaImportService;

/**
 * Tabelle der Import-Läufe (Abgleichseite: letzte 3; Seite „Alle Import-Läufe“: seitenweise), Nutzer 20.11.2026.
 *
 * @var list<array> $runsTable @var array<int,string> $tenants @var bool $importOpen @var ?int $importOpenRun @var array<int,true> $importOpenTenants @var callable $date
 */
$path = '/system/settings/translogica-sync';
$importStatus = ['queued' => 'wartet', 'running' => 'läuft', 'completed' => 'abgeschlossen', 'failed' => 'fehlgeschlagen'];
$importBadge = ['queued' => 'neutral', 'running' => 'info', 'completed' => 'success', 'failed' => 'danger'];
?>
        <?php if ($runsTable === []): ?>
            <p class="w-small w-muted">Noch kein Import-Lauf.</p>
        <?php else: ?>
        <div class="wc-table-wrap">
            <table class="wc-table wc-table--responsive wc-tl-sync__runs">
                <thead><tr><th scope="col">Lauf</th><th scope="col">Mandant / Stufe</th><th scope="col">Ergebnis</th><th scope="col">Aktion</th></tr></thead>
                <tbody>
                <?php foreach ($runsTable as $index => $run): $summary = (array)($run['summary'] ?? []); $counts = (array)($summary['counts'] ?? []); $mode = (string)$run['mode']; ?>
                    <tr>
                        <td data-label="Lauf">
                            <strong>#<?= (int)$run['id'] ?></strong> · <?= e(TranslogicaImportService::MODES[$mode] ?? $mode) ?>
                            <div class="w-small w-muted"><?= e($date($run['started_at'] ?: $run['created_at'])) ?></div>
                        </td>
                        <td data-label="Mandant / Stufe">
                            <?= e($tenants[(int)$run['tenant_id']] ?? ('Mandant '.(int)$run['tenant_id'])) ?>
                            <div class="w-small"><?= $mode === 'undo' ? 'von Lauf #'.(int)$run['undo_of_run_id'] : e((string)$run['stage'] === 'single' ? 'TL-Nr. '.(string)$run['tl_customer_no'] : (TranslogicaImportService::STAGES[(string)$run['stage']] ?? (string)$run['stage'])).($run['row_limit'] !== null ? ' · Anzahl '.(int)$run['row_limit'] : '') ?></div>
                        </td>
                        <td data-label="Ergebnis">
                            <?= Ui::badge($importStatus[(string)$run['status']] ?? (string)$run['status'], $importBadge[(string)$run['status']] ?? 'neutral') ?>
                            <div class="w-small"<?= (int)$run['id'] === (int)($importOpenRun ?? 0) ? ' data-tl-import-message' : '' ?>><?= e((string)$run['message']) ?></div>
                            <?php if ($mode !== 'undo' && $counts !== []): ?><div class="w-small w-muted"><?= (int)($counts['customers_created'] ?? 0) ?> neu angelegt · <?= (int)($counts['customers_updated'] ?? 0) ?> ergänzt</div><?php endif; ?>
                            <?php if ((string)$run['status'] === 'failed' && (string)($run['error_text'] ?? '') !== ''): ?><div class="uk-text-danger w-small"><?= e((string)$run['error_text']) ?></div><?php endif; ?>
                            <?php if ($run['undo_id'] !== null): ?><div class="w-small">Rücknahme: Lauf #<?= (int)$run['undo_id'] ?> (<?= e($importStatus[(string)$run['undo_status']] ?? (string)$run['undo_status']) ?>)</div><?php endif; ?>
                        </td>
                        <td data-label="Aktion">
                            <div class="wc-actions">
                                <?php if ((string)$run['status'] === 'completed'): ?><a class="wc-button wc-button--ghost" href="<?= e($path.'/import-run?id='.(int)$run['id']) ?>"><span uk-icon="list" aria-hidden="true"></span><span>Ergebnis</span></a><?php endif; ?>
                                <?php if ($mode === 'import' && (string)$run['status'] === 'completed' && (int)($run['open_log'] ?? 0) > 0 && !in_array((string)($run['undo_status'] ?? ''), ['queued', 'running'], true)): ?>
                                <form method="post" action="<?= e($path) ?>#tlSyncImport" class="wc-inline-form">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="import_undo"><input type="hidden" name="run" value="<?= (int)$run['id'] ?>"><input type="hidden" name="tenant" value="<?= (int)$run['tenant_id'] ?>">
                                    <button type="submit" class="wc-button wc-button--danger" data-tl-confirm="Lauf #<?= (int)$run['id'] ?> zurücknehmen? Angelegte Daten werden entfernt, geänderte auf den Stand vor dem Import gesetzt – soweit sie seitdem unverändert und nicht verwendet sind."<?= isset($importOpenTenants[(int)$run['tenant_id']]) ? ' disabled aria-disabled="true" title="Für diesen Mandanten wartet oder läuft noch ein Lauf."' : '' ?>><span uk-icon="history" aria-hidden="true"></span><span>Zurücknehmen</span></button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

