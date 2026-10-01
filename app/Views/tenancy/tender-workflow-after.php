<?php use App\Admin\Ui; ?>
<?php if(isset($forms['result'])): ?>
<details class="wc-accordion" open><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="history" aria-hidden="true"></span><span class="wc-accordion__title">Ausschreibungsergebnis dokumentieren</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body">
<p>Erfassen Sie hier die tatsächlich erhaltene Zuschlagsentscheidung. Der Abschluss ändert den Status verbindlich auf „Gewonnen“ oder „Verloren“.</p>
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-result><?php $hidden($forms['result']); ?><div class="wc-form-grid">
<label class="wc-field"><span class="wc-field__label">Ergebnis</span><select class="wc-select" name="result_outcome" required><option value="">Bitte auswählen</option><option value="won">Gewonnen</option><option value="lost">Verloren</option></select></label>
<?= Ui::textField('result_reference','Externer Nachweis oder Referenz','',['required'=>true,'maxlength'=>500]) ?>
<label class="wc-field"><span class="wc-field__label">Entscheidungszeitpunkt</span><input class="wc-input" type="datetime-local" name="decided_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></label>
<label class="wc-field"><span class="wc-field__label">Begründung (bei „Verloren“ erforderlich)</span><textarea class="wc-textarea" name="result_reason" maxlength="1000"></textarea></label>
<label class="wc-field"><span class="wc-field__label">Interne Notiz (optional)</span><textarea class="wc-textarea" name="result_note" maxlength="2000"></textarea></label>
</div><div class="wc-actions"><button class="wc-button wc-button--primary" type="submit">Ergebnis verbindlich dokumentieren</button></div></form></div></details>
<?php elseif($resultRecord): ?>
<details class="wc-accordion" data-tender-result-record><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="history" aria-hidden="true"></span><span class="wc-accordion__title">Dokumentiertes Ausschreibungsergebnis</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><dl>
<dt>Ergebnis</dt><dd><?= $resultRecord['outcome']==='won'?'Gewonnen':'Verloren' ?></dd><dt>Externer Nachweis</dt><dd><?= e($resultRecord['external_reference']) ?></dd>
<dt>Entschieden am</dt><dd><?= e(date('d.m.Y H:i',strtotime($resultRecord['decided_at']))) ?></dd><dt>Dokumentiert von</dt><dd><?= e($resultRecord['recorded_by_name']??'Nicht mehr verfügbar') ?></dd>
<?php if($resultRecord['reason']): ?><dt>Begründung</dt><dd><?= nl2br(e($resultRecord['reason'])) ?></dd><?php endif; ?><?php if($resultRecord['note']): ?><dt>Interne Notiz</dt><dd><?= nl2br(e($resultRecord['note'])) ?></dd><?php endif; ?></dl>
<?php if(isset($forms['withdraw_result'])): ?><form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-result-withdraw><?php $hidden($forms['withdraw_result']); ?><label class="wc-field"><span class="wc-field__label">Begründung der Rücknahme</span><textarea class="wc-textarea" name="correction_reason" maxlength="1000" required></textarea><span class="wc-field__help">Das Ergebnis bleibt im Verlauf erhalten. Der Status kehrt zu „Abgegeben“ zurück und ein korrigiertes Ergebnis kann dokumentiert werden.</span></label><button class="wc-button wc-button--secondary" type="submit">Ergebnis zurücknehmen</button></form><?php endif; ?>
</div></details>
<?php endif; ?>
<?php $withdrawnResults=array_values(array_filter($correctionHistory['results'],static fn(array $entry):bool=>!empty($entry['withdrawn_at'])));$withdrawnSubmissions=array_values(array_filter($correctionHistory['submissions'],static fn(array $entry):bool=>!empty($entry['withdrawn_at']))); ?>
<?php if($withdrawnResults||$withdrawnSubmissions): ?><details class="wc-accordion" data-tender-correction-history><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="history" aria-hidden="true"></span><span class="wc-accordion__title">Korrekturverlauf</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body">
<?php foreach($withdrawnResults as $entry): ?><article><strong>Ergebnis <?= $entry['outcome']==='won'?'„Gewonnen“':'„Verloren“' ?> zurückgenommen</strong><p><?= nl2br(e($entry['withdrawal_reason'])) ?></p><p><?= e($entry['withdrawn_by_name']??'Nicht mehr verfügbar') ?> · <?= e(date('d.m.Y H:i',strtotime($entry['withdrawn_at']))) ?></p></article><?php endforeach; ?>
<?php foreach($withdrawnSubmissions as $entry): ?><article><strong>Abgabe zurückgenommen</strong><p><?= e($entry['external_reference']) ?> · <?= e(date('d.m.Y H:i',strtotime($entry['submitted_at']))) ?></p><p><?= nl2br(e($entry['withdrawal_reason'])) ?></p><p><?= e($entry['withdrawn_by_name']??'Nicht mehr verfügbar') ?> · <?= e(date('d.m.Y H:i',strtotime($entry['withdrawn_at']))) ?></p></article><?php endforeach; ?>
</div></details><?php endif; ?>
<?php if(isset($forms['archive'])||$archives): ?><details class="wc-accordion" data-tender-archives><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="history" aria-hidden="true"></span><span class="wc-accordion__title">Abschlussarchiv</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body">
<p>Das Abschlussarchiv hält den festgehaltenen Dokumentstand, Freigabe, Abgabe, Ergebnis und den bisherigen Korrekturverlauf gemeinsam und unveränderlich fest.</p>
<?php if(isset($forms['archive'])): ?><form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" data-tender-archive-create><?php $hidden($forms['archive']); ?><button class="wc-button wc-button--primary" type="submit">Abschlussarchiv erstellen</button></form><?php endif; ?>
<?php foreach($archives as $archive): ?><article data-tender-archive>
<p><strong><?= $archive['outcome']==='won'?'Gewonnen':'Verloren' ?></strong> · Ergebnis #<?= (int)$archive['result_id'] ?> · <?= empty($archive['withdrawn_at'])?'Aktueller Abschluss':'Durch spätere Korrektur ersetzt' ?></p>
<p>Erstellt von <?= e($archive['created_by_name']??'Nicht mehr verfügbar') ?> am <?= e(date('d.m.Y H:i',strtotime($archive['created_at']))) ?> · <?= e(number_format((int)$archive['size_bytes']/1024,1,',','.')) ?> KiB</p>
<p><small class="wc-integrity-hash">SHA-256: <?= e($archive['sha256']) ?></small></p>
<?= Ui::button('Abschlussarchiv herunterladen','/system/tenders/archive-download?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'archive'=>(int)$archive['id']]),'secondary') ?>
</article><?php endforeach; ?>
</div></details><?php endif; ?>
<?php if(isset($forms['new_round'])): ?>
<details class="wc-accordion" id="new-customer-round"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="history" aria-hidden="true"></span><span class="wc-accordion__title">Weitere Kundenrunde</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body">
<p>Eigener Entwurf für das gleiche Unternehmen mit neuer Abgabefrist. Titel, Beschreibung, Kategorie und Priorität werden übernommen. Ansprechpartner und Zuständigkeit werden in der neuen Runde festgelegt. Unterlagen, Preisanfragen und Freigaben gehören jeweils zu ihrer Runde; die bisherige Runde bleibt unverändert.</p>
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-new-round><?php $hidden($forms['new_round']); ?>
<div class="wc-form-grid">
<?= Ui::textField('round_title','Titel der neuen Kundenrunde',(string)$row['title'],['required'=>true,'maxlength'=>255]) ?>
<label class="wc-field"><span class="wc-field__label">Neue Abgabefrist</span><input class="wc-input" type="datetime-local" name="round_deadline" required></label>
<?php if(isset($roundReasonOptions)): ?>
<label class="wc-field"><span class="wc-field__label">Anlass der neuen Kundenrunde</span><select class="wc-select" name="round_reason_code" required><option value="">Bitte wählen</option><?php foreach($roundReasonOptions as $reasonCode=>$reasonLabel): ?><option value="<?= e($reasonCode) ?>"><?= e($reasonLabel) ?></option><?php endforeach; ?></select></label>
<label class="wc-field"><span class="wc-field__label">Details zum Anlass (optional)</span><input class="wc-input" name="round_reason" maxlength="1000"></label>
<?php else: ?><label class="wc-field wc-form-grid__full"><span class="wc-field__label">Anlass der neuen Kundenrunde</span><textarea class="wc-textarea" name="round_reason" maxlength="1000" required></textarea></label><?php endif; ?>
</div><div class="wc-actions"><button class="wc-button wc-button--primary" type="submit">Neue Kundenrunde anlegen</button></div>
</form></div></details>
<?php endif; ?>
