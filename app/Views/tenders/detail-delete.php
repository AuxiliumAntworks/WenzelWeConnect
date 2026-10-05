<?php if (!empty($deleteFields)): ?>
<form method="post" action="<?= e('/system/tenders/delete?tenant='.(int)$tenant) ?>" onsubmit="return confirm('Ausschreibung in den Papierkorb verschieben? Dokumente und Nachweise bleiben erhalten. Der Vorgang kann wiederhergestellt werden.');">
<?= csrf_field() ?>
<input type="hidden" name="tender_id" value="<?= (int)$id ?>">
<?php foreach ($deleteFields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<?= \App\Admin\Ui::button('Ausschreibung löschen','','danger','trash',['type'=>'submit']) ?>
</form>
<?php endif; ?>
