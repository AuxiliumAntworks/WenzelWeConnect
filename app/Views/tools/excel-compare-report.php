<?php if ($error !== ''): ?>
<div class="uk-alert-danger" role="alert"><?= e($error) ?></div>
<?php elseif ($report !== null): ?>
<section class="wc-section" aria-labelledby="excel-report-title">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 id="excel-report-title" class="wc-section__title">Vergleichsbericht</h2></div></div>
    <div class="wc-section__body">
        <div class="wc-form-grid">
            <div class="wc-field"><span>Alte Datei</span><div class="wc-field__value uk-text-break"><?= e($report['old_name']) ?></div></div>
            <div class="wc-field"><span>Neue Datei</span><div class="wc-field__value uk-text-break"><?= e($report['new_name']) ?></div></div>
        </div>
        <p><strong><?= count($report['changes']) ?> Unterschiede</strong> · Zellen: <?= $report['counts']['changed'] ?> geändert, <?= $report['counts']['added'] ?> hinzugefügt, <?= $report['counts']['removed'] ?> entfernt.</p>
        <p>Blätter: <?= $report['old_sheets'] ?> alt / <?= $report['new_sheets'] ?> neu · <?= $report['counts']['sheets_added'] ?> hinzugefügt, <?= $report['counts']['sheets_removed'] ?> entfernt.</p>
        <?php if (!$report['changes']): ?>
            <div class="uk-alert-success" role="status">Keine Unterschiede in den verglichenen Zellinhalten und Blättern.</div>
        <?php else: ?>
            <?php if (count($report['changes']) > 200): ?><div class="uk-alert-primary">Vorschau: erste 200 Unterschiede. Der Excel-Bericht enthält alle <?= count($report['changes']) ?> Unterschiede.</div><?php endif; ?>
            <div class="w-table-wrap">
                <table class="wc-table wc-table--responsive uk-table uk-table-small uk-table-divider uk-table-middle">
                    <caption class="uk-hidden-visually">Unterschiede nach Blatt und Zellposition</caption>
                    <thead><tr><th scope="col">Blatt / Zelle</th><th scope="col">Unterschied</th><th scope="col">Alter Inhalt</th><th scope="col">Neuer Inhalt</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($report['changes'], 0, 200) as $change): ?>
                        <tr><td data-label="Blatt / Zelle" class="uk-text-break"><strong><?= e($change['sheet']) ?></strong><br><?= e($change['cell']) ?></td><td data-label="Unterschied"><?= e($change['kind']) ?></td><td data-label="Alter Inhalt" class="uk-text-break"><?= nl2br(e($change['old'])) ?></td><td data-label="Neuer Inhalt" class="uk-text-break"><?= nl2br(e($change['new'])) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>
