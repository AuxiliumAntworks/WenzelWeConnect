<?php

\page_start('Excel-Abgleich', 'Unternehmenslisten mit WeConnect abgleichen und bestätigte Treffer taggen');
if (!empty($flash)) {
    echo '<div class="uk-alert-'.e($flash['type'] === 'danger' ? 'danger' : 'success').'" uk-alert>'.e((string)$flash['message']).'</div>';
}
?>
<div class="w-actionbar">
    <div><h2 class="w-card-title uk-margin-remove">Neuen Abgleich starten</h2><p class="w-card-subtitle uk-margin-small-top">Die Originaldatei bleibt unverändert. Das Ergebnis wird als neue Excel-Datei bereitgestellt.</p></div>
    <?php if (!empty($canManageTags)): ?><div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/customer-tags"><span uk-icon="tag"></span> Tags verwalten</a></div><?php endif; ?>
</div>
<?php if (empty($tags)): ?>
    <div class="uk-alert-warning" uk-alert>Vor dem ersten Abgleich muss ein aktiver Unternehmens-Tag<?= !empty($canManageTags) ? ' unter <a href="/system/settings/customer-tags">Unternehmens-Tags</a>' : ' durch einen Administrator' ?> angelegt werden.</div>
<?php else: ?>
    <form method="post" action="/system/tools/customer-reconciliation/upload" enctype="multipart/form-data" class="w-form-panel">
        <?= \csrf_field() ?>
        <div class="uk-grid-small uk-flex-bottom" uk-grid>
            <div class="uk-width-expand@m"><label class="uk-form-label" for="reconciliationWorkbook">Excel-Datei</label><input class="uk-input" id="reconciliationWorkbook" type="file" name="workbook" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required><div class="w-small w-muted uk-margin-small-top">Format .xlsx, maximal 20 MB, erstes Tabellenblatt wird ausgewertet.</div></div>
            <div><button class="uk-button w-primary"><span uk-icon="upload"></span> Hochladen &amp; zuordnen</button></div>
        </div>
    </form>
<?php endif; ?>

<div class="uk-card uk-card-default w-card w-table-card uk-margin-top">
    <div class="uk-card-header"><h3 class="w-section-title uk-margin-remove">Letzte Abgleiche</h3></div>
    <div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-hover uk-table-middle">
        <thead><tr><th>Datei</th><th>Tag</th><th>Status</th><th>Datensätze</th><th>Erstellt</th><th class="uk-text-right">Aktion</th></tr></thead>
        <tbody>
        <?php foreach ($imports as $import): ?>
            <tr>
                <td><strong><?= e((string)$import['original_filename']) ?></strong><div class="w-small w-muted"><?= e(substr((string)$import['import_token'], 0, 8)) ?></div></td>
                <td><?= e((string)($import['tag_name'] ?? '—')) ?></td>
                <td><span class="uk-label <?= $import['status'] === 'completed' ? 'uk-label-success' : (in_array($import['status'], ['analyzed','queued','processing'], true) ? 'uk-label-warning' : '') ?>"><?= e(['uploaded'=>'Zuordnung offen','queued'=>'In Warteschlange','processing'=>'Wird verarbeitet','analyzed'=>'Prüfung offen','completed'=>'Abgeschlossen','failed'=>'Fehlgeschlagen'][(string)$import['status']] ?? (string)$import['status']) ?></span></td>
                <td><?= (int)$import['total_rows'] ?><?php if ((int)$import['tagged_rows'] > 0): ?><div class="w-small w-muted"><?= (int)$import['tagged_rows'] ?> bestätigt</div><?php endif; ?></td>
                <td><?= e(date('d.m.Y H:i', strtotime((string)$import['created_at']))) ?></td>
                <td class="uk-text-right"><?php if ($import['status'] === 'uploaded' || $import['status'] === 'failed'): ?><a class="uk-button uk-button-small uk-button-default" href="/system/tools/customer-reconciliation/map?token=<?= e((string)$import['import_token']) ?>">Zuordnen</a><?php elseif (in_array($import['status'], ['queued','processing'], true)): ?><a class="uk-button uk-button-small uk-button-default" href="/system/tools/customer-reconciliation/progress?token=<?= e((string)$import['import_token']) ?>">Fortschritt</a><?php else: ?><a class="uk-button uk-button-small uk-button-default" href="/system/tools/customer-reconciliation/review?token=<?= e((string)$import['import_token']) ?>">Öffnen</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($imports)): ?><tr><td colspan="6" class="uk-text-center w-muted">Noch keine Abgleiche vorhanden.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php \page_end(); ?>
