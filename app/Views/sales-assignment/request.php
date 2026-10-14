<?php \page_start('Kundenbetreuer-Änderung anfordern'); ?>
<p><a href="<?= e($back) ?>">Zurück zu <?= e((string)$target['label']) ?></a></p>
<?php if($error!==''): ?><div class="uk-alert-danger" uk-alert data-w-toast-ignore="1"><?= e($error) ?></div><?php endif; ?>
<?php if($result!==null): ?>
<div class="uk-alert-success" uk-alert data-w-toast-ignore="1">Anforderung #<?= (int)$result['id'] ?> ist gespeichert. Die Kundenbetreuer-Zuordnung bleibt bis zur Freigabe unverändert.</div>
<?php if($result['notification_status']!=='sent'): ?><div class="uk-alert-warning" uk-alert data-w-toast-ignore="1">Die Benachrichtigung konnte nicht versendet werden. Die Anforderung ist für die definierten Benutzer unter Kundenbetreuer-Änderungsanforderungen sichtbar.</div><?php endif; ?>
<?php else: ?>
<form method="post" class="w-form-panel">
<?= csrf_field() ?><input type="hidden" name="entity_type" value="<?= e($type) ?>"><input type="hidden" name="entity_id" value="<?= (int)$id ?>">
<p>Änderung für <strong><?= e((string)$target['label']) ?></strong>. Der in den Einstellungen festgelegte Benutzer wird informiert.</p>
<?php if($type==='customer'): ?><p>Diese Anforderung betrifft die Standard-Zuordnung des Kunden. Bestehende Angebote mit eigener Zuordnung werden dadurch nicht überschrieben.</p><?php endif; ?>
<p>Bisheriger Kundenbetreuer: <strong><?= e($currentLabel) ?></strong></p>
<label>Gewünschter Kundenbetreuer</label><select class="uk-select" name="contact_id"><option value="0">Zuordnung entfernen</option>
<?php foreach(\App\Services\PersonNameService::forList($options) as $contact): ?><option value="<?= (int)$contact['id'] ?>"<?= ((int)($_POST['contact_id']??-1)===(int)$contact['id']?' selected':'') ?>><?= e(\App\Services\OfferContactRoleService::optionLabel($contact)) ?></option><?php endforeach; ?>
</select><label class="uk-margin-top uk-display-block">Begründung *</label><textarea data-editorjs="off" data-plain-text="1" class="uk-textarea" name="reason" rows="4" maxlength="4000" required><?= e((string)($_POST['reason']??'')) ?></textarea>
<button type="submit" class="uk-button w-primary uk-margin-top">Änderung anfordern</button>
</form>
<?php endif; \page_end(); ?>
