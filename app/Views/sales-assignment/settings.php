<?php \page_start('Kundenbetreuer-Zuordnungen','Berechtigte Benutzer und Benachrichtigungsempfänger festlegen.'); ?>
<?php if($saved): ?><div class="uk-alert-success" uk-alert>Gespeichert.</div><?php endif; ?>
<?php if($error!==''): ?><div class="uk-alert-danger" uk-alert><?= e($error) ?></div><?php endif; ?>
<form method="post" class="w-form-panel">
<?= csrf_field() ?><input type="hidden" name="action" value="settings">
<fieldset class="uk-fieldset"><legend class="uk-legend">Benutzer mit Änderungsrecht</legend>
<p>Diese Einstellungen können auch unter <a href="/system/users">Benutzerverwaltung → Benutzer bearbeiten → Kundenbetreuer-Zuordnungen</a> je Benutzer gepflegt werden.</p>
<p>Diese Benutzer dürfen Kundenbetreuer-Zuordnungen ändern und Änderungsanforderungen entscheiden. Auch Superadmins und Sysadmin benötigen hierfür eine ausdrückliche Auswahl.</p>
<?php foreach(\App\Services\PersonNameService::forList($users) as $user): ?>
<label class="uk-display-block uk-margin-small"><input class="uk-checkbox" type="checkbox" name="user_ids[]" value="<?= (int)$user['id'] ?>"<?= in_array((int)$user['id'],$config['user_ids'],true)?' checked':'' ?>> <?= e($user['name'].' · '.$user['email']) ?></label>
<?php endforeach; ?>
</fieldset>
<label class="uk-display-block uk-margin-top">Benutzer für Benachrichtigungen</label>
<select class="uk-select" name="recipient_id"><option value="0">Kein Empfänger</option>
<?php foreach(\App\Services\PersonNameService::forList($users) as $user): ?><option value="<?= (int)$user['id'] ?>"<?= $config['recipient_id']===(int)$user['id']?' selected':'' ?>><?= e($user['name'].' · '.$user['email']) ?></option><?php endforeach; ?>
</select><p class="w-small w-muted">Der Empfänger muss oben ausgewählt sein und eine gültige E-Mail-Adresse haben. Ohne ausgewählte Benutzer ist die Zuordnungsänderung deaktiviert. Die Konfiguration bleibt Superadmins und Sysadmin vorbehalten.</p>
<button class="uk-button w-primary">Einstellungen speichern</button>
</form>
<?php \page_end(); ?>
