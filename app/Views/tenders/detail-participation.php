<?php if(!empty($participationFields)): ?>
<details class="wc-accordion" data-tender-participation <?= $guide['stopped']?'open':'' ?>>
<summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="icon: <?= $guide['stopped']?'refresh':'ban' ?>" aria-hidden="true"></span><span class="wc-accordion__title"><?= $guide['stopped']?'Teilnahme wieder aufnehmen':'Nicht angeboten – Teilnahme beenden' ?></span><span class="wc-accordion__chevron" uk-icon="icon: chevron-down" aria-hidden="true"></span></summary>
<div class="wc-accordion__body">
<p><?= $guide['stopped']?'Diesen Vorgang als Entwurf wieder öffnen. Geschlossene Anfragen, alte Freigaben und widerrufene Kundenlinks bleiben geschlossen.':'Die Teilnahme kann in jedem Schritt beendet werden. Offene Preisanfragen und Freigaben werden geschlossen, aktive Kundenlinks widerrufen. Dokumente, Entscheidungen und Abgabenachweise bleiben erhalten.' ?></p>
<?php if(!$guide['stopped']): ?><p class="wc-field__help">Ein bereits gestarteter E-Mail-Versand lässt sich dadurch nicht zurückrufen. Sein tatsächliches Ergebnis bleibt in Schritt 7 nachvollziehbar.</p><?php endif; ?>
<form method="post" action="<?= e($detailUrl('participation')) ?>" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><?php foreach($participationFields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<div class="wc-form-grid"><label class="wc-field"><span class="wc-field__label">Begründung<?= $guide['stopped']?' *':' (optional)' ?></span><textarea class="wc-textarea" name="reason" rows="2" maxlength="1000" <?= $guide['stopped']?'required':'' ?>></textarea></label></div>
<div class="wc-actions"><button class="wc-button wc-button--<?= $guide['stopped']?'primary':'danger' ?>" type="submit"><?= $guide['stopped']?'Teilnahme wieder aufnehmen':'Nicht angeboten setzen' ?></button></div>
</form></div></details>
<?php endif; ?>
<?php if(!empty($participationHistory)): ?>
<details class="wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="icon: history" aria-hidden="true"></span><span class="wc-accordion__title">Verlauf der Teilnahme</span><span class="wc-accordion__chevron" uk-icon="icon: chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body">
<?php foreach($participationHistory as $event): ?><p><strong><?= $event['operation']==='resume'?'Teilnahme wieder aufgenommen':'Nicht angeboten – Teilnahme beendet' ?></strong> · <?= e(date('d.m.Y H:i',strtotime($event['occurred_at']))) ?> · <?= e($event['actor_name']??'Nicht mehr verfügbar') ?><br><?= nl2br(e($event['reason'])) ?></p><?php endforeach; ?>
</div></details>
<?php endif; ?>
