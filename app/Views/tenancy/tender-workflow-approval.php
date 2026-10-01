<?php use App\Admin\Ui; ?>
<?php if($round): ?>
<div class="wc-stack wc-stack--vertical"><div class="">
<p>Freigaberunde #<?= (int)$round['id'] ?> · Erfasst am <?= e(date('d.m.Y H:i',strtotime($round['created_at']))) ?></p>
<p data-approval-status><strong><?= e($labels[$round['status']]) ?></strong> · <?= $round['mode']==='none'?'Ohne Prüferfreigabe':($round['mode']==='any'?'1 von X – eine Zustimmung genügt':'X von X – alle ausgewählten Prüfer') ?></p>
<?php if(in_array($round['status'],['approved','prepared'],true)): ?><p><?= $resultRecord?'Das Ausschreibungsergebnis wurde dokumentiert. Abgabe, Ergebnis und festgehaltener Stand bleiben gesperrt.':($submission?'Die externe Abgabe wurde dokumentiert. Der festgehaltene Stand bleibt gesperrt.':'Der Dokumentstand bleibt gesperrt; die Ausschreibung wurde noch nicht eingereicht.') ?></p><?php elseif($round['status']==='pending'): ?><p>Der geprüfte Stand bleibt bis zur Entscheidung gesperrt.</p><?php elseif(($row['status_code']??'')==='not_offered'): ?><p>Die Teilnahme ist beendet. Für eine neue Bearbeitung zuerst die Teilnahme mit Begründung wieder aufnehmen.</p><?php else: ?><p>Die Ausschreibung kann überarbeitet und erneut zur Freigabe vorgelegt werden.</p><?php endif; ?>
<?php if($round['decisions']): ?><div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Prüfer</th><th scope="col">Entscheidung</th><th scope="col">Begründung</th><th scope="col">Entschieden am</th></tr></thead><tbody><?php foreach($round['decisions'] as $decision): ?><tr><td data-label="Prüfer"><?= e($decision['name']??'Benutzer') ?></td><td data-label="Entscheidung"><?= e($round['status']==='stopped'&&$decision['status']==='pending'?'Keine Entscheidung bis Teilnahmeende':$labels[$decision['status']]) ?></td><td data-label="Begründung"><?= e($decision['note']??'') ?></td><td data-label="Entschieden am"><?= empty($decision['decided_at'])?'–':e(date('d.m.Y H:i',strtotime($decision['decided_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php if(!empty($round['reopened'])): ?><p><?= e($round['reopened']['reason']) ?></p><?php endif; ?>
</div></div>
<?php endif; ?>
<?php if(isset($forms['reopen'])): ?>
<div class="wc-stack wc-stack--vertical"><h3>Bearbeitung wieder aufnehmen</h3><div class="">
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-reopen><?php $hidden($forms['reopen']); ?>
<div class="wc-form-grid"><label class="wc-field wc-form-grid__full"><span class="wc-field__label">Begründung der Wiedereröffnung</span><textarea class="wc-textarea" name="reopen_reason" maxlength="1000" required></textarea><span class="wc-field__help"><?= !empty($workflow['legacy'])?'Der Altstatus wird auf Entwurf zurückgesetzt.':'Die aktuelle Freigabe wird zur Überarbeitung zurückgenommen.' ?> Die bisherigen Entscheidungen und Belege bleiben erhalten. Bestehende Kundenlinks werden widerrufen; für eine neue Einreichung gelten die aktuellen Freigaberegeln.</span></label></div>
<div class="wc-actions"><button class="wc-button wc-button--secondary" type="submit">Zur Bearbeitung öffnen</button></div>
</form></div></div>
<?php endif; ?>
<?php if(isset($forms['request'])): ?>
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-approval-request id="tender-request-approval">
    <?php $hidden($forms['request']); ?>
    <h3 class="w-card-title">Interne Ansprechpartner</h3>
    <p class="w-card-subtitle">Freigaberegel und Prüfer gelten für diese Ausschreibung und werden beim Start der Runde festgeschrieben. Es erfolgt kein Versand.</p>
    <div class="wc-field uk-margin-top" data-tender-approval-people data-approval-people="<?= e(json_encode($people,JSON_THROW_ON_ERROR)) ?>">
        <label class="wc-field__label" for="approval-people">Prüfer auswählen</label>
        <input id="approval-people" class="wc-input" type="search" placeholder="Name oder E-Mail suchen">
        <input type="hidden" data-approval-selected data-company-picker-hint="">
        <div class="w-tender-approval-grid uk-margin-top">
            <?php foreach($people as $person): ?>
            <label class="w-tender-approval-option">
                <input class="uk-checkbox" type="checkbox" name="approver_user_ids[]" value="<?= (int)$person['id'] ?>">
                <span><strong><?= e($person['name']) ?></strong><span><?= e($person['subline']) ?></span><em>Benutzer</em></span>
            </label>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if(!$people): ?><div class="w-empty">Keine berechtigten Prüfer vorhanden. In „Mandanten &amp; Rechte“ sind Ausschreibungsfreigaben (Stufe 3) sowie Lesezugriff auf Ausschreibungen und Dokumente erforderlich.</div><?php endif; ?>
    <div class="wc-form-grid uk-margin-top">
        <div class="wc-field"><label class="wc-field__label" for="approval-mode">Freigaberegel</label><select id="approval-mode" name="approval_mode" class="wc-select" aria-describedby="approval-mode-help" required><option value="">Bitte auswählen</option><option value="any">1 von X – eine Zustimmung genügt</option><option value="all">X von X – alle ausgewählten Prüfer</option></select><p class="wc-field__help" id="approval-mode-help">Bei „1 von X“ ist die Runde erst abgelehnt, wenn alle Prüfer ablehnen. Bei „X von X“ genügt eine Ablehnung. Eine Ablehnung benötigt eine Begründung.</p></div>
    </div>
    <div class="uk-margin-top uk-flex uk-flex-right"><div class="w-actions">
        <?= Ui::button('Abbrechen',$backUrl,'secondary') ?>
        <?= Ui::button('Zur Freigabe senden','','primary','check',['type'=>'submit','disabled'=>!$people]) ?>
    </div></div>
</form>
<?php endif; ?>
<?php if(isset($forms['approved'])||isset($forms['rejected'])): ?><div class="wc-stack wc-stack--vertical"><h3>Entscheidung</h3><div class=" wc-form-grid">
<?php foreach(['approved'=>'Freigeben','rejected'=>'Ablehnen'] as $operation=>$label): if(!isset($forms[$operation]))continue; ?>
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical"><?php $hidden($forms[$operation]); ?><div class="wc-field"><label class="wc-field__label" for="note-<?= e($operation) ?>">Begründung <?= $operation==='rejected'?'(Pflichtfeld)':'(optional)' ?></label><textarea class="wc-textarea" id="note-<?= e($operation) ?>" name="note" maxlength="1000" <?= $operation==='rejected'?'required':'' ?>></textarea></div><button type="submit" class="wc-button wc-button--<?= $operation==='approved'?'primary':'secondary' ?>"><?= e($label) ?></button></form>
<?php endforeach; ?>
</div></div><?php endif; ?>
