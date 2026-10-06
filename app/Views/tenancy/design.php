<?php
use App\Admin\Ui;
use App\Tenancy\TenantDesignCatalog as Catalog;
page_start('Mandantendesign','Grundwert, eigene Werte und Übernahme zwischen Mandanten.');
$hidden=static function()use($fields){echo csrf_field();foreach($fields as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';};
$write=(bool)$panel['target']['can_write'];
?>
<script src="/assets/admin/tenant-design.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tenant-design.js'),0,16)) ?>" defer></script>
<div class="wc-stack wc-stack--vertical tenant-design-page">
<?php require __DIR__.'/design-nav.php'; ?>
<?= Ui::alert('Designwerte gelten für den ausgewählten Designkontext. Musterseite und PDF-Vorschau zeigen auch ungespeicherte Änderungen.','info','Mandantendesign') ?>
<?php if(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<?php if($draft): ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Änderungen prüfen · <?= e($panel['target']['name']) ?></h2></header><div class="wc-section__body">
<p><?= e($draft['reason']) ?>. Erst Speichern übernimmt diesen Stand.</p>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Wert</th><th>Bisher</th><th>Vorschau</th></tr></thead><tbody>
<?php $changed=0;foreach(Catalog::FIELDS as $key=>$field):$oldOwn=array_key_exists($key,$panel['own']);$newOwn=array_key_exists($key,$draft['values']);if($panel['effective'][$key]===$effective[$key]&&$oldOwn===$newOwn)continue;$changed++; ?>
<tr><td data-label="Wert"><?= e($field[0]) ?></td><td data-label="Bisher"><?php if($key==='logo' && $panel['effective'][$key]): ?><img class="tenant-design-logo" src="<?= e($panel['effective'][$key]) ?>" alt="Bisheriges Logo"><?php else: ?><?= $key==='logo'?'Kein Logo':e($panel['effective'][$key]) ?><?php endif; ?> · <?= $oldOwn?'Eigene Werte':'Grundwert' ?></td><td data-label="Vorschau"><?php if($key==='logo' && $effective[$key]): ?><img class="tenant-design-logo" src="<?= e($effective[$key]) ?>" alt="Logo-Vorschau"><?php else: ?><?= $key==='logo'?'Kein Logo':e($effective[$key]) ?><?php endif; ?> · <?= $newOwn?'Eigene Werte':'Grundwert' ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if(!$changed): ?><p>Keine Änderungen.</p><?php endif; ?>
<form method="post" action="/system/settings/tenant-design"><?php $hidden(); ?><input type="hidden" name="operation" value="save"><input type="hidden" name="draft" value="<?= e($draftId) ?>"><div class="wc-stack"><?= Ui::button('Design speichern','','secondary','check',['data-tenant-save' => '', 'type'=>'submit']) ?><?= Ui::button('Vorschau verwerfen','/system/settings/tenant-design?scope='.$scope,'secondary','close') ?></div></form>
</div></section>
<?php else: ?>
<noscript><p>Für den Wechsel zwischen Grundwert und eigenen Werten bitte JavaScript aktivieren.</p></noscript>
<form method="post" action="/system/settings/tenant-design" enctype="multipart/form-data" class="wc-stack wc-stack--vertical" data-design-dirty>
<?php $hidden(); ?><input type="hidden" name="operation" value="preview">
<?php foreach(Catalog::GROUPS as $group=>$title): ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title"><?= e($title) ?></h2></header><div class="wc-section__body wc-form-grid">
<?php foreach(Catalog::FIELDS as $key=>$field):if($field[1]!==$group)continue;$own=array_key_exists($key,$panel['own']);$editable=$write&&($scope===0||$own); ?>
<div class="tenant-design-field" data-design-field data-base-value="<?= e($panel['base'][$key]) ?>">
<?php if($scope!==0): ?>
<div class="tenant-design-source">
<?= Ui::checkbox('own[]','Eigene Werte',$own,$key,'',['id'=>'own-'.$key,'disabled'=>!$write,'aria-label'=>$field[0].': Eigene Werte']) ?>
<span class="wc-field__help" data-design-source aria-live="polite"><?= $own?'Eigene Werte':'Grundwert verwenden' ?></span>
</div>
<?php endif; ?>
<?php if($key==='logo'): ?>
<div class="wc-field"><label class="wc-field__label" for="design-logo">Logo hochladen</label><input class="wc-input" id="design-logo" type="file" name="logo" accept="image/png,image/jpeg,image/svg+xml" <?= $editable?'':'disabled' ?>><span class="wc-field__help">PNG, JPEG, SVG · maximal 512 KB</span></div>
<?= Ui::checkbox('remove_logo','Logo entfernen',false,'1','',['disabled'=>!$editable]) ?>
<img class="tenant-design-logo" data-design-logo src="<?= e($effective['logo']?:'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>')) ?>" alt="Aktuelles Logo" <?= $effective['logo']?'':'hidden' ?>><p data-design-no-logo <?= $effective['logo']?'hidden':'' ?>>Kein Logo hinterlegt.</p>
<?php elseif($field[3]==='font'): ?>
<div class="wc-field"><label class="wc-field__label" for="design-<?= e($key) ?>"><?= e($field[0]) ?></label><?= Ui::dropdown('values['.$key.']',array_combine(Catalog::FONTS,Catalog::FONTS),$effective[$key],'design-'.$key,$editable?[]:['disabled'=>true]) ?></div>
<?php else: ?>
<?= Ui::textField('values['.$key.']',$field[0],$effective[$key],['id'=>'design-'.$key,'disabled'=>!$editable,'maxlength'=>190],$field[3]==='color'?'Farbwert im Format #RRGGBB':'') ?>
<?php endif; ?>

</div><?php endforeach; ?></div></section>
<?php endforeach; ?>
<?php if($write): ?><div class="wc-stack"><?= Ui::button('Änderungen als Vorschau prüfen','','secondary','eye',['type'=>'submit']) ?><?php if($scope!==0): ?><button class="wc-button wc-button--secondary" type="button" data-design-inherit>Alle Werte auf Grundwert zurücksetzen</button><?php endif; ?></div><?php endif; ?>
</form>
<?php if($write): ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Design übernehmen</h2></header><div class="wc-section__body">
<p>Gruppen auswählen und Quelle anklicken. Die Übernahme wird vor dem Speichern verglichen. Kopierte Werte bleiben unabhängig von späteren Änderungen der Quelle.</p>
<form method="post" action="/system/settings/tenant-design"><?php $hidden(); ?><input type="hidden" name="operation" value="copy"><div class="wc-stack">
<?php foreach(Catalog::GROUPS as $key=>$label): ?><?= Ui::checkbox('groups[]',$label,$key!=='logo',$key,'',['id'=>'copy-'.$key]) ?><?php endforeach; ?></div><div class="wc-stack">
<?php foreach($panel['contexts'] as $context):if((int)$context['scope_id']===$scope)continue; ?><?= Ui::button('Von '.$context['name'].' übernehmen','','secondary','copy',['type'=>'submit','name'=>'source','value'=>$context['scope_id']]) ?><?php endforeach; ?></div></form>
</div></section>
<?php endif; ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Designstände</h2></header><div class="wc-section__body"><p class="wc-field__help">Letzte 20 Stände · Serverzeit. Wiederherstellen zeigt zuerst eine Vorschau; geerbte Werte verwenden den aktuellen Grundwert.</p>
<?php foreach($panel['history'] as $event): ?><form method="post" action="/system/settings/tenant-design" class="wc-stack"><?php $hidden(); ?><input type="hidden" name="operation" value="restore"><input type="hidden" name="history" value="<?= (int)$event['id'] ?>"><span><?= e($event['occurred_at'].' · '.$event['reason']) ?> · Benutzer #<?= (int)$event['actor_id'] ?></span><?php if($write): ?><?= Ui::button('Stand prüfen','','secondary','history',['type'=>'submit']) ?><?php endif; ?></form><?php endforeach; ?>
</div></section>
<?php endif; ?></div><?php page_end(); ?>
