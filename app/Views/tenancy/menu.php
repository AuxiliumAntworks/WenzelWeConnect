<?php
use App\Admin\Ui;
page_start('Menüstruktur je Mandant','Bestehende Menüpunkte benennen, gruppieren, sortieren und ausblenden.');
$hidden=static function()use($fields){echo csrf_field();foreach($fields as $key=>$value)echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';};
?>
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandantenmenüs">
<?php foreach($tenants as $target): ?><a class="w-tab-button" href="<?= e('/system/settings/tenant-menu?tenant='.$target['id']) ?>" <?= (int)$target['id']===$tenant?'aria-current="page"':'' ?>><?= e($target['name']) ?></a><?php endforeach; ?>
</nav></div>
<p><strong><?= e($panel['target']['name']) ?></strong> · Die Vorschau verändert den Arbeitsmandanten nicht.</p>
<div class="wc-actions"><?= Ui::button('Design bearbeiten','/system/settings/tenant-design?scope='.$tenant,'secondary','paint-bucket') ?><?= Ui::button('Design prüfen','/system/settings/design-patterns?scope='.$tenant,'secondary','eye') ?></div>
<?php if(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<?= Ui::alert('Die Navigation im Seitenkopf zeigt diesen Menüstand. Fachliche Rechte gelten weiterhin. Persönliche Schnellzugriffe und das Benutzermenü bleiben unabhängig von dieser Struktur erreichbar.','info','Menüvorschau') ?>
<section class="wc-card"><h2 class="wc-card__title"><?= $preview?'Ungespeicherte Vorschau':'Gespeicherte Menüstruktur' ?></h2>
<div class="wc-form-grid">
<?php foreach($navigation as $group): ?><div><h3><?= e($group['label']) ?></h3><?php foreach($group['sections'] as $section=>$items): ?><?php if($section!==''): ?><h4><?= e($section) ?></h4><?php endif; ?><ul><?php foreach($items as $item): ?><li><?= e($item[1]) ?> <small><?= e($item[0]) ?></small></li><?php endforeach; ?></ul><?php endforeach; ?></div><?php endforeach; ?>
</div></section>
<?php if($preview): ?>
<form method="post" action="/system/settings/tenant-menu"><?php $hidden(); ?><input type="hidden" name="operation" value="save"><input type="hidden" name="draft" value="<?= e($id) ?>"><div class="wc-actions"><?= Ui::button('Menüstruktur speichern','','secondary','check',['data-tenant-save' => '', 'type'=>'submit']) ?><?= Ui::button('Verwerfen','/system/settings/tenant-menu?tenant='.$tenant,'secondary','close') ?></div></form>
<?php endif; ?>
<?php if (!$preview): ?>
<form method="post" action="/system/settings/tenant-menu" data-menu-editor>
<?php $hidden(); ?><input type="hidden" name="operation" value="preview">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Bereich / Ziel</th><th>Bezeichnung</th><th>Gruppe</th><th>Reihenfolge</th><th>Sichtbarkeit</th></tr></thead><tbody>
<?php $orders=[];foreach($entries as $key=>$entry):$order=$orders[$entry['group']]??0;$orders[$entry['group']]=$order+1;$value=$values[$key]??['label'=>$entry['label'],'section'=>$entry['section'],'order'=>$order,'hidden'=>0]; ?>
<tr><td data-label="Bereich / Ziel"><?= e($navigation[$entry['group']]['label']) ?><br><small><?= e($entry['href']) ?></small></td>
<td data-label="Bezeichnung"><input class="wc-input" aria-label="<?= e('Bezeichnung: '.$entry['label']) ?>" name="items[<?= e($key) ?>][label]" value="<?= e($value['label']) ?>" maxlength="100" required></td>
<td data-label="Gruppe"><input class="wc-input" aria-label="<?= e('Gruppe: '.$entry['label']) ?>" name="items[<?= e($key) ?>][section]" value="<?= e($value['section']) ?>" maxlength="100" <?= $entry['group']==='main'?'readonly':'' ?>></td>
<td data-label="Reihenfolge"><input class="wc-input" aria-label="<?= e('Reihenfolge: '.$entry['label']) ?>" type="number" name="items[<?= e($key) ?>][order]" value="<?= (int)$value['order'] ?>" min="0" max="9999" required></td>
<td data-label="Sichtbarkeit"><label><input type="checkbox" name="items[<?= e($key) ?>][hidden]" value="1" <?= $value['hidden']?'checked':'' ?>> Ausblenden</label></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="wc-field__help">Kleinere Reihenfolgen stehen zuerst. Gleiche Gruppenbezeichnungen fassen Einträge innerhalb ihres Bereichs zusammen. Leere Gruppenbezeichnungen zeigen keinen Zwischenkopf.</p>
<?= Ui::button('Änderungen prüfen','','secondary','eye',['type'=>'submit']) ?>
</form>
<form method="post" action="/system/settings/tenant-menu"><?php $hidden(); ?><input type="hidden" name="operation" value="reset"><?= Ui::button('Standardstruktur prüfen','','secondary','refresh',['type'=>'submit']) ?></form>
<?php endif; page_end(); ?>
