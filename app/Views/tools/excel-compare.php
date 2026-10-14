<?php
use App\Services\ExcelComparisonService;
\page_back_action('/system', 'Zurück zum Dashboard');
\page_start('Excel-Vergleicher', 'Zwei Excel-Dateien nach Blattname und Zellposition vergleichen.');
?>
<form id="excel-compare-form" method="post" action="/system/tools/excel-compare" enctype="multipart/form-data" class="wc-section">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Excel-Dateien</h2></div></div>
    <div class="wc-section__body">
        <?= csrf_field() ?>
        <div class="wc-form-grid">
            <div class="wc-field">
                <label for="excel-old">Alte Datei</label>
                <input id="excel-old" class="uk-input" type="file" name="old_file" accept=".xlsx" required aria-describedby="excel-limits">
            </div>
            <div class="wc-field">
                <label for="excel-new">Neue Datei</label>
                <input id="excel-new" class="uk-input" type="file" name="new_file" accept=".xlsx" required aria-describedby="excel-limits">
            </div>
        </div>
        <p id="excel-limits" class="w-small w-muted">.xlsx · maximal 10 MB, 100 Blätter und 50.000 gespeicherte Zellen je Datei. Keine dauerhafte Ablage der hochgeladenen Dateien.</p>
        <div class="w-actions">
            <button class="uk-button uk-button-primary" type="submit" name="output" value="compare">Vergleichen</button>
            <button class="uk-button uk-button-default" type="submit" name="output" value="xlsx">Excel-Bericht herunterladen</button>
        </div>
        <p class="w-small w-muted"><?= e(ExcelComparisonService::SCOPE) ?></p>
    </div>
</form>
<div id="excel-compare-result" class="uk-margin-top" aria-live="polite">
<?php require __DIR__.'/excel-compare-report.php'; ?>
</div>
<?php $asset = '/assets/admin/excel-compare.js'; ?>
<script src="<?= e($asset.'?v='.hash_file('sha256', dirname(__DIR__, 3).'/public'.$asset)) ?>" defer></script>
<?php \page_end(); ?>
