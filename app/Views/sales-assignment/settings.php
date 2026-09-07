<?php \page_start('Außendienst-Zuordnungen','Benachrichtigungsempfänger festlegen und Änderungsanforderungen prüfen.'); ?>
<?php if($saved): ?><div class="uk-alert-success" uk-alert>Gespeichert.</div><?php endif; ?>
<?php if($error!==''): ?><div class="uk-alert-danger" uk-alert><?= e($error) ?></div><?php endif; ?>
<form method="post" class="w-form-panel">
<?= csrf_field() ?><input type="hidden" name="action" value="settings">
<label>Superadmin für Änderungsanforderungen</label>
<select class="uk-select" name="superadmin_id" required><option value="">Bitte auswählen</option>
<?php foreach($superadmins as $user): ?><option value="<?= (int)$user['id'] ?>"<?= $selected===(int)$user['id']?' selected':'' ?>><?= e($user['name'].' · '.$user['email']) ?></option><?php endforeach; ?>
</select><p class="w-small w-muted">Nur aktive Superadmins mit gültiger E-Mail-Adresse können benachrichtigt werden. Die Berechtigung „Außendienst-Zuordnungen ändern“ wird separat in der Rollenverwaltung vergeben.</p>
<button class="uk-button w-primary">Einstellungen speichern</button>
</form>
<h2>Änderungsanforderungen</h2>
<?php if(!$requests): ?><p>Keine Anforderungen vorhanden.</p><?php endif; ?>
<?php foreach($requests as $request): ?>
<section class="uk-card uk-card-default uk-card-body uk-margin" id="request-<?= (int)$request['id'] ?>">
<h3>#<?= (int)$request['id'] ?> · <?= e((string)($request['customer_name']??$request['offer_number']??'Nicht mehr vorhanden')) ?></h3>
<p><a href="/admin/<?= $request['entity_type']==='customer'?'customers':'offers' ?>/show?id=<?= (int)$request['entity_id'] ?>">Kunde / Angebot öffnen</a></p>
<p>Angefordert von <?= e((string)$request['requester_name']) ?> · <?= e((string)$request['created_at']) ?></p>
<p>Bisheriger Außendienst: <?= e($request['previous_sales_label']) ?></p>
<p>Gewünschter Außendienst: <strong><?= e((string)($request['requested_contact_name']??(!empty($request['requested_contact_id'])?'Kontakt #'.(int)$request['requested_contact_id'].' (nicht mehr vorhanden)':'Zuordnung entfernen'))) ?></strong></p>
<p><?= nl2br(e((string)$request['reason'])) ?></p>
<p>Status: <?= e(['pending'=>'Offen','approved'=>'Freigegeben','rejected'=>'Abgelehnt'][$request['status']]??$request['status']) ?></p>
<?php if($request['notification_status']!=='sent'): ?><p class="uk-text-warning">Benachrichtigung ausstehend/fehlgeschlagen: <?= e((string)$request['notification_error']) ?></p><?php endif; ?>
<?php if($request['status']==='pending'): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
<label>Entscheidungskommentar</label><textarea class="uk-textarea" name="decision_note" maxlength="4000"></textarea>
<button class="uk-button w-primary uk-margin-small-top" name="action" value="approve">Freigeben und Zuordnung ändern</button>
<button class="uk-button uk-button-default uk-margin-small-top" name="action" value="reject">Ablehnen</button>
</form>
<?php elseif(!empty($request['decision_note'])): ?><p><?= nl2br(e((string)$request['decision_note'])) ?></p><?php endif; ?>
</section>
<?php endforeach; \page_end(); ?>
