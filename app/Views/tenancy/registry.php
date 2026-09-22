<?php
use App\Admin\Ui;
page_start('Mandantenpflege','Mandanten anlegen und Stammdaten verwalten.');
$target=$panel['target'];
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Neue Mandanten werden deaktiviert angelegt. Ihre Aktivierung wird verfügbar, sobald die Datentrennung in allen betroffenen Systembereichen umgesetzt ist.','info','Lokale Testverwaltung') ?>
<nav class="wc-stack" aria-label="Mandantenverwaltung">
<?= Ui::button('Benutzerzuordnung','/system/settings/tenant-memberships'.($id?'?tenant='.$id:''),'secondary','users') ?>
<?php if(\App\Http\Controller\TenantOperationSettingsController::enabled()): ?><?= Ui::button('Mailversand','/system/settings/tenant-operations?area=mail','secondary','mail') ?><?= Ui::button('Nummernkreise','/system/settings/tenant-operations?area=numbering','secondary','list') ?><?php endif; ?>
<?php if(\App\Http\Controller\TenantDesignController::enabled()): ?><?= Ui::button('Mandantendesign','/system/settings/tenant-design','secondary','paint-bucket') ?><?php endif; ?>
<?= Ui::button('Mandanten & Rechte','/system/settings/tenant-rights','secondary','users') ?>
<?= Ui::button('Neuer Mandant','/system/settings/tenants#tenant-form','secondary','plus') ?>
</nav>
<?php if($error): ?><?= Ui::alert($error,'danger','Nicht gespeichert') ?><?php elseif(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Mandantenübersicht</h2></div></header><div class="wc-section__body">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Mandant</th><th>Kürzel</th><th>Einstiegsdomain</th><th>Zugriffsstatus</th><th>Aktion</th></tr></thead><tbody>
<?php foreach($panel['tenants'] as $tenant): ?><tr><td data-label="Mandant"><?= e($tenant['name']) ?></td><td data-label="Kürzel"><?= e($tenant['code']) ?></td><td data-label="Einstiegsdomain"><?= e($tenant['entry_domain']??'Nicht hinterlegt') ?></td><td data-label="Zugriffsstatus"><?= Ui::badge((int)$tenant['access_enabled']===1?'Lokal freigeschaltet':'Deaktiviert','neutral') ?></td><td data-label="Aktion"><?= Ui::button('Bearbeiten','/system/settings/tenants?id='.(int)$tenant['id'].'#tenant-form','secondary','file-edit') ?></td></tr><?php endforeach; ?>
</tbody></table></div></div></section>
<section class="wc-section" id="tenant-form"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= $id?'Mandant bearbeiten':'Mandant anlegen' ?></h2></div></header><div class="wc-section__body">
<form method="post" action="/system/settings/tenants" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><input type="hidden" name="context" value="<?= e($fields['context']) ?>"><input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
<?= Ui::textField('name','Mandantenname',$submitted['name']??$target['name'],['required'=>true,'maxlength'=>190]) ?>
<?= Ui::textField('code','Mandantenkürzel',$id?$target['code']:($submitted['code']??''),['required'=>true,'maxlength'=>32,'readonly'=>$id>0,'pattern'=>'[a-z][a-z0-9_-]{1,31}'],'Eindeutiges Kürzel, z. B. wenzel. Nach der Anlage unveränderlich.') ?>
<?= Ui::textField('entry_domain','Einstiegsdomain',$submitted['entry_domain']??$target['entry_domain']??'', ['maxlength'=>253,'placeholder'=>'weconnect.global-mind.at'],'Domain ohne https://, Port oder Pfad. Jede Domain kann nur einem Mandanten gehören. Leer lassen, wenn noch keine Domain feststeht.') ?>
<?= Ui::alert('Das Speichern ordnet die Domain zu. DNS, Webserver und Zertifikat müssen separat eingerichtet sein; der Mandant wird dadurch nicht aktiviert.','info','Domainzuordnung') ?>
<p class="wc-field__help">Die Stammdatenpflege vergibt keine Mitgliedschaften oder Rollen und ordnet keine bestehenden Daten zu.</p>
<div class="wc-stack"><?= Ui::button($id?'Änderungen speichern':'Mandant anlegen','','secondary','check',['type'=>'submit']) ?><?= Ui::button('Zurück zur Übersicht','/system/settings/tenants','secondary','arrow-left') ?></div>
</form></div></section>
<?php if($id): ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Änderungshistorie</h2></div></header><div class="wc-section__body">
<p class="wc-field__help">Letzte 20 Änderungen · Serverzeit</p>
<?php if(!$panel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Änderungen über diese Mandantenpflege werden hier protokolliert.','history') ?><?php else: ?>
<ul><?php foreach($panel['history'] as $event): $before=json_decode($event['before_values']??'null',true);$after=json_decode($event['after_values'],true); ?><li><?= e($event['occurred_at']) ?> · Benutzer #<?= (int)$event['actor_id'] ?> · <?= e($before?($before['name'].' → '.$after['name']):('Angelegt: '.$after['name'].' ('.$after['code'].')')) ?> · Domain: <?= e($before['entry_domain']??'Nicht hinterlegt') ?> → <?= e($after['entry_domain']??'Nicht hinterlegt') ?></li><?php endforeach; ?></ul>
<?php endif; ?></div></section>
<?php endif; ?></div><?php page_end(); ?>
