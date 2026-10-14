<?php if($canConfigure): ?>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top" id="sales-assignment-access">
<h3>Kundenbetreuer-Zuordnungen</h3>
<?php if($saved): ?><div class="uk-alert-success" uk-alert>Kundenbetreuer-Einstellungen gespeichert.</div><?php endif; ?>
<?php if($error!==''): ?><div class="uk-alert-danger" uk-alert><?= e($error) ?></div><?php endif; ?>
<?php if($id>0): ?>
<form method="post" action="/system/users/sales-assignment-access">
<?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$id ?>">
<label class="uk-display-block"><input class="uk-checkbox" type="checkbox" name="sales_assignment_allowed" value="1"<?= $allowed?' checked':'' ?>> Darf Kundenbetreuer-Zuordnungen ändern und Änderungsanforderungen entscheiden</label>
<label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="sales_assignment_recipient" value="1"<?= $recipient?' checked':'' ?>> Änderungsanforderungen an diesen Benutzer senden</label>
<p class="w-small w-muted">Als Empfänger ersetzt dieser Benutzer den bisherigen Benachrichtigungsempfänger. Er muss aktiv und zur Änderung berechtigt sein sowie eine gültige E-Mail-Adresse haben. Superadmin- und Sysadminrechte gewähren allein kein Änderungsrecht.</p>
<button class="uk-button w-primary">Kundenbetreuer-Einstellungen speichern</button>
</form>
<?php else: ?><p>Den Benutzer zuerst anlegen, anschließend können diese Einstellungen gepflegt werden.</p><?php endif; ?>
</section>
<?php endif; ?>
