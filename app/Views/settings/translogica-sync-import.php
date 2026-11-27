<?php

declare(strict_types=1);

use App\Admin\Ui;
use App\Services\TranslogicaImportService;

/**
 * Bereich „Import“ des Translogica-Abgleichs (Paket C, Layout freigegeben 19.11.2026): Stufe, Mandant, Anzahl,
 * „Trockenlauf“ / „Import starten“ und die letzten Import-Läufe mit „Zurücknehmen“. Nur aktive Sysadmins (Seitenrecht).
 *
 * @var array $import @var array<int,string> $tenants @var int $tenantId @var string $path @var callable $date
 */
$runs = $import['runs'] ?? [];
$importOpen = !empty($import['open']);
$importOpenRun = $import['open_run'] ?? null;
$importOpenTenants = (array)($import['open_tenants'] ?? []);
$importStatus = ['queued' => 'wartet', 'running' => 'läuft', 'completed' => 'abgeschlossen', 'failed' => 'fehlgeschlagen'];
$importBadge = ['queued' => 'neutral', 'running' => 'info', 'completed' => 'success', 'failed' => 'danger'];
?>
<section class="wc-section" id="tlSyncImport"<?= $importOpenRun !== null ? ' data-import-run="'.(int)$importOpenRun.'"' : '' ?>>
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Import</h2></div></div>
    <div class="wc-section__body">
        <p class="w-small w-muted">Schreibt Translogica-Daten nach WeConnect. Jeder Lauf liest Translogica und WeConnect neu. Der Trockenlauf zeigt dieselben Zahlen, speichert aber nichts. Prüffälle werden nur nach „Freigeben“ in der Detailzeile importiert, ausgeschlossene nie.</p>
        <form method="post" action="<?= e($path) ?>#tlSyncImport" class="wc-tl-sync__import-form" data-tl-import-form novalidate>
            <?= csrf_field() ?><input type="hidden" name="action" value="import_start">
            <div class="wc-form-grid">
                <div class="wc-field wc-form-grid__third">
                    <label class="wc-field__label" for="tlImportStage">Stufe</label>
                    <select class="wc-select" id="tlImportStage" name="stage">
                        <?php foreach (TranslogicaImportService::STAGES as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="wc-field wc-form-grid__third">
                    <label class="wc-field__label" for="tlImportTenant">Mandant</label>
                    <select class="wc-select" id="tlImportTenant" name="tenant">
                        <?php foreach ($tenants as $id => $name): ?><option value="<?= (int)$id ?>"<?= (int)$id === $tenantId ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="wc-field wc-form-grid__third">
                    <label class="wc-field__label" for="tlImportLimit">Anzahl</label>
                    <input class="wc-input" id="tlImportLimit" name="limit" type="number" min="1" max="10000" step="1" inputmode="numeric" placeholder="alle">
                    <div class="wc-field__help">Leer = alle. Reihenfolge wie in der Ergebnisliste.</div>
                </div>
            </div>
            <div class="wc-actions">
                <button type="submit" class="wc-button wc-button--secondary" name="mode" value="dry"><span uk-icon="search" aria-hidden="true"></span><span>Trockenlauf</span></button>
                <button type="submit" class="wc-button wc-button--primary" name="mode" value="import" data-tl-confirm="Import jetzt starten? Die Daten werden in WeConnect geschrieben (Zurücknehmen ist möglich)."><span uk-icon="play" aria-hidden="true"></span><span>Import starten</span></button>
            </div>
        </form>

        <h3 class="wc-tl-sync__subtitle">Letzte 3 Import-Läufe</h3>
        <?php $runsTable = $runs; require __DIR__.'/translogica-import-runs-table.php'; ?>
        <?php if ((int)($import['total_runs'] ?? 0) > count($runs)): ?><p class="wc-tl-sync__more-runs"><a class="wc-button wc-button--ghost" href="<?= e($path.'/import-runs') ?>"><span uk-icon="list" aria-hidden="true"></span><span>Alle Import-Läufe (<?= (int)$import['total_runs'] ?>)</span></a></p><?php endif; ?>
    </div>
</section>
