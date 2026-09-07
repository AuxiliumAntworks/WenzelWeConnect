<?php \page_start('Außendienst-Änderung anfordern'); ?>
<p><a href="<?= e($back) ?>">Zurück zu <?= e((string)$target['label']) ?></a></p>
<?php if($error!==''): ?><div class="uk-alert-danger" uk-alert><?= e($error) ?></div><?php endif; ?>
<?php if($result!==null): ?>
<div class="uk-alert-success" uk-alert>Anforderung #<?= (int)$result['id'] ?> ist gespeichert. Die Außendienst-Zuordnung bleibt bis zur Freigabe unverändert.</div>
<?php if($result['notification_status']!=='sent'): ?><div class="uk-alert-warning" uk-alert>Die Benachrichtigung konnte nicht versendet werden. Die Anforderung ist für die definierten Benutzer unter Außendienst-Änderungsanforderungen sichtbar.</div><?php endif; ?>
<?php else: ?>
<form method="post" class="w-form-panel">
<?= csrf_field() ?><input type="hidden" name="entity_type" value="<?= e($type) ?>"><input type="hidden" name="entity_id" value="<?= (int)$id ?>">
<p>Änderung für <strong><?= e((string)$target['label']) ?></strong>. Der in den Einstellungen festgelegte Benutzer wird informiert.</p>
<?php if($type==='customer'): ?><p>Diese Anforderung betrifft die Standard-Zuordnung des Kunden. Bestehende Angebote mit eigener Zuordnung werden dadurch nicht überschrieben.</p><?php endif; ?>
<p>Bisheriger Außendienst: <strong><?= e($currentLabel) ?></strong></p>
<label>Gewünschter Außendienst</label><select class="uk-select" name="contact_id"><option value="0">Zuordnung entfernen</option>
<?php foreach($options as $contact): ?><option value="<?= (int)$contact['id'] ?>"<?= ((int)($_POST['contact_id']??-1)===(int)$contact['id']?' selected':'') ?>><?= e(\App\Services\OfferContactRoleService::optionLabel($contact)) ?></option><?php endforeach; ?>
</select><label class="uk-margin-top uk-display-block">Begründung *</label><textarea class="uk-textarea" name="reason" rows="4" maxlength="4000" required><?= e((string)($_POST['reason']??'')) ?></textarea>
<button class="uk-button w-primary uk-margin-top">Änderung anfordern</button>
</form>
<?php endif; \page_end(); ?>
