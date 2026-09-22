<?php if ($id > 0): ?>
<section class="uk-card uk-card-default uk-card-body uk-margin-top" id="notification-preferences">
<h3>Benachrichtigungen &amp; Angebots-PDF</h3>
<p class="w-small w-muted">Mail ein/aus je Ereignis. Diese Einstellungen kann der Benutzer auch in seinem Profil pflegen. Sicherheitsmails und bewusst versendete Kundenmails gehören nicht zu diesen Benachrichtigungen.</p>
<?php if ($error !== ''): ?><div class="uk-alert-danger" uk-alert><?= e($error) ?></div><?php endif; ?>
<?php if ($saved): ?><div class="uk-alert-success" uk-alert>Einstellungen gespeichert.</div><?php endif; ?>
<form method="post" action="/system/users/notification-preferences">
<?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$id ?>">
<?php $lastGroup=''; foreach ($definitions as $key=>$definition): ?>
<?php if ($lastGroup!==$definition['group']): $lastGroup=$definition['group']; ?><h4><?= e($lastGroup) ?></h4><?php endif; ?>
<div class="uk-margin-small">
<label><input class="uk-checkbox" type="checkbox" name="preferences[<?= e($definition['input_name']) ?>]" value="1"<?= \App\Services\UserPreferenceService::booleanValue($values,$key) ? ' checked' : '' ?>> <?= e($definition['label']) ?></label>
<div class="w-small w-muted"><?= e($definition['description']) ?></div>
</div>
<?php endforeach; ?>
<button class="uk-button w-primary" type="submit">Benachrichtigungen &amp; PDF-Vorbelegung speichern</button>
</form></section>
<?php endif; ?>
