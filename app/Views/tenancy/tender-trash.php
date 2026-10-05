<?php
use App\Admin\Ui;
page_back_action('/system/tenders?tenant='.(int)$tenant, 'Zur Übersicht');
page_start('Papierkorb', 'Ausschreibungen');
?>
<form method="get" action="/system/tenders/trash" class="w-actionbar">
<input type="hidden" name="tenant" value="<?= (int)$tenant ?>">
<div><label class="wc-field__label" for="tender-trash-search">Ausschreibung oder Kunde</label>
<input class="uk-input" id="tender-trash-search" name="q" value="<?= e($query) ?>" maxlength="120" type="search"></div>
<div class="w-actions"><?= Ui::button('Suchen','','secondary','search',['type'=>'submit']) ?></div>
</form>
<?= \App\Views\PaginationRenderer::render($_GET + ['tenant'=>$tenant], '/system/tenders/trash', $pagination) ?>
<div class="wc-table-wrap">
<table class="wc-table wc-table--responsive">
<thead><tr><th scope="col">Ausschreibung / Kunde</th><th scope="col">Status</th><th scope="col">Gelöscht</th><th scope="col">Aktion</th></tr></thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr><td data-label="Ausschreibung" class="uk-text-break">#<?= (int)$row['id'] ?> · <?= e($row['title']) ?><div class="wc-field__help"><?= e($row['customer_name']) ?></div></td>
<td data-label="Status"><?= e(\App\Services\TenderCatalogService::statusLabel($row['status_code'])) ?></td>
<td data-label="Gelöscht"><?= e(date('d.m.Y H:i', strtotime($row['deleted_at']))) ?><div class="wc-field__help"><?= e($row['deleted_by_name'] ?? '—') ?></div></td>
<td data-label="Aktion"><form method="post" action="<?= e('/system/tenders/restore?tenant='.(int)$tenant) ?>" onsubmit="return confirm('Ausschreibung wiederherstellen? Der bisherige Status bleibt erhalten; gültige Kundenlinks und Erinnerungen werden wieder verfügbar.');">
<?= csrf_field() ?><input type="hidden" name="tender_id" value="<?= (int)$row['id'] ?>">
<?php foreach ($row['fields'] as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<?= Ui::button('Wiederherstellen','','secondary','refresh',['type'=>'submit']) ?>
</form></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4">Keine Ausschreibungen im Papierkorb<?= $query!==''?' für diese Suche':'' ?>.</td></tr><?php endif; ?>
</tbody></table></div>
<?php page_end(); ?>
