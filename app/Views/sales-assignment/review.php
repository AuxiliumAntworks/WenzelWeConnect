<?php \page_start('Kundenbetreuer-Änderungsanforderungen','Angeforderte Zuordnungen prüfen und entscheiden.'); ?>
<?php if($saved): ?><div class="uk-alert-success" uk-alert data-w-toast-ignore="1">Entscheidung gespeichert.</div><?php endif; ?>
<?php if($error!==''): ?><div class="uk-alert-danger" uk-alert data-w-toast-ignore="1"><?= e($error) ?></div><?php endif; ?>
<h2>Änderungsanforderungen</h2>
<?php if(!$requests): ?><p>Keine Anforderungen vorhanden.</p><?php endif; ?>
<?php foreach($requests as $request): ?>
<section class="uk-card uk-card-default uk-card-body uk-margin" id="request-<?= (int)$request['id'] ?>">
<h3>#<?= (int)$request['id'] ?> · <?= e((string)($request['customer_name']??$request['offer_number']??'Nicht mehr vorhanden')) ?></h3>
<?php // Nutzerentscheidung Z2 (26.11.2026): Mandant der Anforderung; Link öffnet den Kunden im Mandanten. ?>
<?php if(!empty($request['tenant_name'])): ?><p>Mandant: <?= e((string)$request['tenant_name']) ?></p><?php endif; ?>
<p><a href="/system/<?= $request['entity_type']==='customer'?'customers':'offers' ?>/show?id=<?= (int)$request['entity_id'] ?><?= !empty($request['request_tenant_id'])?'&amp;tenant='.(int)$request['request_tenant_id']:'' ?>">Kunde / Angebot öffnen</a></p>
<p>Angefordert von <?= e((string)$request['requester_name']) ?> · <?= e((string)$request['created_at']) ?></p>
<p>Bisheriger Kundenbetreuer: <?= e($request['previous_sales_label']) ?></p>
<p>Gewünschter Kundenbetreuer: <strong><?= e((string)($request['requested_contact_name']??(!empty($request['requested_contact_id'])?'Kontakt #'.(int)$request['requested_contact_id'].' (nicht mehr vorhanden)':'Zuordnung entfernen'))) ?></strong></p>
<p><?= nl2br(e((string)$request['reason'])) ?></p>
<p>Status: <?= e(['pending'=>'Offen','approved'=>'Freigegeben','rejected'=>'Abgelehnt'][$request['status']]??$request['status']) ?></p>
<?php if($request['notification_status']!=='sent'): ?><p class="uk-text-warning">Benachrichtigung ausstehend/fehlgeschlagen: <?= e((string)$request['notification_error']) ?></p><?php endif; ?>
<?php if($request['status']==='pending'): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
<label>Entscheidungskommentar</label><textarea data-editorjs="off" data-plain-text="1" class="uk-textarea" name="decision_note" maxlength="4000"></textarea>
<button type="submit" class="uk-button w-primary uk-margin-small-top" name="action" value="approve">Freigeben und Zuordnung ändern</button>
<button type="submit" class="uk-button uk-button-default uk-margin-small-top" name="action" value="reject">Ablehnen</button>
</form>
<?php elseif(!empty($request['decision_note'])): ?><p><?= nl2br(e((string)$request['decision_note'])) ?></p><?php endif; ?>
</section>
<?php endforeach; \page_end(); ?>
