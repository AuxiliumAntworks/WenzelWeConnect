<?php if(isset($forms['reopen'])): ?>
<?php if(!empty($plainApproval)): ?>
<section class="wc-section uk-margin-top" id="tender-reopen" aria-labelledby="tender-reopen-title">
<header class="wc-section__header"><span class="wc-section__icon" uk-icon="icon: pencil" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="tender-reopen-title">Bearbeitung wieder aufnehmen</h2><p class="wc-section__subtitle">Optionale Überarbeitung · Keine Voraussetzung für die Freigabe</p></div></header>
<div class="wc-section__body">
<?php else: ?>
<div class="wc-stack wc-stack--vertical"><h3>Bearbeitung wieder aufnehmen</h3><div>
<?php endif; ?>
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-reopen><?php $hidden($forms['reopen']); ?>
<div class="wc-form-grid"><label class="wc-field wc-form-grid__full"><span class="wc-field__label">Begründung der Wiedereröffnung</span><textarea class="wc-textarea" name="reopen_reason" maxlength="1000" required></textarea><span class="wc-field__help"><?= !empty($workflow['legacy'])?'Der Altstatus wird auf Entwurf zurückgesetzt.':'Die aktuelle Freigabe wird zur Überarbeitung zurückgenommen.' ?> Die bisherigen Entscheidungen und Belege bleiben erhalten. Bestehende Kundenlinks werden widerrufen; für eine neue Einreichung gelten die aktuellen Freigaberegeln.</span></label></div>
<div class="wc-actions"><button class="wc-button wc-button--secondary" type="submit">Zur Bearbeitung öffnen</button></div>
</form>
</div><?php if(!empty($plainApproval)): ?></section><?php else: ?></div><?php endif; ?>
<?php endif; ?>
