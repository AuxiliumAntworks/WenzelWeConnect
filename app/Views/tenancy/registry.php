<?php
use App\Admin\Ui;
page_start('Mandantenpflege','Mandanten anlegen und Stammdaten verwalten.');
$target=$panel['target'];
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Neue Mandanten werden deaktiviert angelegt. Ihre Aktivierung wird verfügbar, sobald die Datentrennung in allen betroffenen Systembereichen umgesetzt ist.','info','Mandantenpflege') ?>
<nav class="wc-stack" aria-label="Mandantenverwaltung">
<?= Ui::button('Firmendaten','/system/settings/tenant-company-contact'.($id?'?tenant='.$id:''),'secondary','home') ?>
<?= Ui::button('Benutzerzuordnung','/system/settings/tenant-memberships'.($id?'?tenant='.$id:''),'secondary','users') ?>
<?php if(\App\Auth\Auth::isSysadmin()): ?><?= Ui::button('Mandantenfreigaben','/system/settings/tenant-releases'.($id?'?tenant='.$id:''),'secondary','unlock') ?><?php endif; ?>
<?php if(\App\Http\Controller\TenantOperationSettingsController::enabled()): ?><?= Ui::button('Mailversand','/system/settings/tenant-operations?area=mail','secondary','mail') ?><?= Ui::button('Nummernkreise','/system/settings/tenant-operations?area=numbering','secondary','list') ?><?php endif; ?>
<?php if(\App\Http\Controller\TenantDesignController::enabled()): ?><?= Ui::button('Mandantendesign','/system/settings/tenant-design','secondary','paint-bucket') ?><?php endif; ?>
<?= Ui::button('Mandanten & Rechte','/system/settings/tenant-rights','secondary','users') ?>
<?= Ui::button('Neuer Mandant','/system/settings/tenants#tenant-form','secondary','plus') ?>
</nav>
<?php if($error): ?><?= Ui::alert($error,'danger','Nicht gespeichert') ?><?php elseif(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Mandantenübersicht</h2></div></header><div class="wc-section__body">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Mandant</th><th>Kürzel</th><th>Einstiegsdomain</th><th>Zugriffsstatus</th><th>Aktion</th></tr></thead><tbody>
<?php foreach($panel['tenants'] as $tenant): ?><tr><td data-label="Mandant"><?= e($tenant['name']) ?></td><td data-label="Kürzel"><?= e($tenant['code']) ?></td><td data-label="Einstiegsdomain"><?= e($tenant['entry_domain']??'Nicht hinterlegt') ?></td><td data-label="Zugriffsstatus"><?= Ui::badge((int)$tenant['access_enabled']===1?'Freigeschaltet':'Deaktiviert','neutral') ?></td><td data-label="Aktion"><?= Ui::button('Bearbeiten','/system/settings/tenants?id='.(int)$tenant['id'].'#tenant-form','secondary','file-edit') ?></td></tr><?php endforeach; ?>
</tbody></table></div></div></section>
<section class="wc-section" id="tenant-form"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= $id?'Mandant bearbeiten':'Mandant anlegen' ?></h2></div></header><div class="wc-section__body">
<form method="post" action="/system/settings/tenants" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><input type="hidden" name="context" value="<?= e($fields['context']) ?>"><input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
<?php if(!$id): ?>
<fieldset class="uk-fieldset wc-stack wc-stack--vertical"><legend class="wc-field__label">Grundkonfiguration</legend>
<?php $selectedTemplate=(int)($submitted['template']??($templates[0]['id']??0)); ?>
<?php foreach($templates as $template): $defaults=$template['values']['customer_defaults']; ?>
<label><input class="uk-radio" type="radio" name="template" value="<?= (int)$template['id'] ?>" <?= $selectedTemplate===(int)$template['id']?'checked':'' ?>> <strong><?= e($template['name']) ?></strong> · Stand <?= e($template['captured_at']) ?></label>
<p class="wc-field__help">Zahlungsziel <?= (int)$defaults['customer_default_payment_terms_days'] ?> Tage · Fakturenlauf <?= (int)$defaults['customer_default_invoice_cycle_days'] ?> Tage · Design einschließlich Markenbezeichnung, Logo und PDF-Gestaltung · Menüstruktur</p>
<?php endforeach; ?>
<label><input class="uk-radio" type="radio" name="template" value="0" <?= $selectedTemplate===0?'checked':'' ?>> Basiswerte verwenden</label>
<p class="wc-field__help"><?= $templates?'Mit Vorlage werden eigene Werte einmalig kopiert. Ohne eigene Werte gelten die Basiswerte. Spätere Änderungen bei Wenzel oder an der Vorlage ändern diesen Mandanten nicht. Markenangaben nach der Anlage prüfen.':'Noch keine Einrichtungsvorlage vorhanden.' ?> Zugänge, Berechtigungen, Mailkonten, Nummernkreise und Geschäftsdaten werden nicht übernommen.</p>
</fieldset>
<?php endif; ?>
<?= Ui::textField('name','Mandantenname',$submitted['name']??$target['name'],['required'=>true,'maxlength'=>190]) ?>
<?= Ui::textField('code','Mandantenkürzel',$id?$target['code']:($submitted['code']??''),['required'=>true,'maxlength'=>32,'readonly'=>$id>0,'pattern'=>'[a-z][a-z0-9_-]{1,31}'],'Eindeutiges Kürzel, z. B. wenzel. Nach der Anlage unveränderlich.') ?>
<?= Ui::textField('entry_domain','Einstiegsdomain',$submitted['entry_domain']??$target['entry_domain']??'', ['maxlength'=>253,'placeholder'=>'weconnect.global-mind.at'],'Domain ohne https://, Port oder Pfad. Mehrere Mandanten dürfen dieselbe Domain verwenden. Leer lassen, wenn noch keine Domain feststeht.') ?>
<?= Ui::alert('Das Speichern ordnet die Domain zu. DNS, Webserver und Zertifikat müssen separat eingerichtet sein; der Mandant wird dadurch nicht aktiviert.','info','Domainzuordnung') ?>
<p class="wc-field__help">Die Stammdatenpflege vergibt keine Mitgliedschaften oder Rollen und ordnet keine bestehenden Daten zu.</p>
<div class="wc-stack"><?= Ui::button($id?'Änderungen speichern':'Mandant anlegen','','secondary','check',['type'=>'submit']) ?><?= Ui::button('Zurück zur Übersicht','/system/settings/tenants','secondary','arrow-left') ?></div>
</form></div></section>
<?php if($id): ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Änderungshistorie</h2></div></header><div class="wc-section__body">
<p class="wc-field__help">Letzte 20 Änderungen · Serverzeit</p>
<?php if(!$panel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Änderungen über diese Mandantenpflege werden hier protokolliert.','history') ?><?php else: ?>
<ul><?php foreach($panel['history'] as $event): $before=json_decode($event['before_values']??'null',true);$after=json_decode($event['after_values'],true); ?><li><?= e($event['occurred_at']) ?> · Benutzer #<?= (int)$event['actor_id'] ?> · <?= e($before?($before['name'].' → '.$after['name']):('Angelegt: '.$after['name'].' ('.$after['code'].')')) ?><?php if(isset($after['setup_template'])): ?> · Vorlage: <?= e($after['setup_template']['name']) ?> (Stand <?= e($after['setup_template']['captured_at']) ?>)<?php endif; ?> · Domain: <?= e($before['entry_domain']??'Nicht hinterlegt') ?> → <?= e($after['entry_domain']??'Nicht hinterlegt') ?></li><?php endforeach; ?></ul>
<?php endif; ?></div></section>
<?php endif; ?></div><?php page_end(); ?>
