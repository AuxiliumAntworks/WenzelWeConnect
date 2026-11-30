<?php use App\Admin\Ui; ?>
<?php if(isset($forms['submit'])): ?>
<div class="wc-stack wc-stack--vertical"><h3>Abgabe dokumentieren</h3><div class="">
<p>Dieses Formular protokolliert eine bereits außerhalb von WeConnect erfolgte Einreichung. Es versendet keine Dateien und überträgt nichts an ein Portal.</p>
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-submission><?php $hidden($forms['submit']); ?><div class="wc-form-grid">
<?php if(!empty($submissionTabs)): ?><input type="hidden" name="channel" value="other" data-submission-channel><?php else: ?>
<label class="wc-field"><span class="wc-field__label">Abgabeweg</span><select class="wc-select" name="channel" required><option value="portal">Ausschreibungsportal</option><option value="email">E-Mail</option><option value="other">Sonstiger Weg</option></select></label><?php endif; ?>
<label class="wc-field"><span class="wc-field__label">Tatsächlicher Abgabezeitpunkt</span><input class="wc-input" type="datetime-local" name="submitted_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></label>
<label class="wc-field wc-form-grid__full"><span class="wc-field__label">Interne Notiz (optional)</span><textarea class="wc-textarea" name="submission_note" maxlength="2000"></textarea></label>
</div><div class="wc-actions"><button class="wc-button wc-button--primary" type="submit">Abgabe verbindlich dokumentieren</button></div></form></div></div>
<?php elseif($submission): ?>
<div class="wc-stack wc-stack--vertical" data-tender-submission-record><h3>Dokumentierte Abgabe</h3><div class=""><dl>
<dt>Abgabeweg</dt><dd><?= e(['portal'=>'Ausschreibungsportal','email'=>'E-Mail','other'=>'Sonstiger Weg'][$submission['channel']]??$submission['channel']) ?></dd>
<?php if($submission['destination']!==''): ?><dt>Ziel</dt><dd><?= e($submission['destination']) ?></dd><?php endif; ?><?php if($submission['external_reference']!==''): ?><dt>Externer Nachweis</dt><dd><?= e($submission['external_reference']) ?></dd><?php endif; ?>
<dt>Abgegeben am</dt><dd><?= e(date('d.m.Y H:i',strtotime($submission['submitted_at']))) ?></dd><dt>Dokumentiert von</dt><dd><?= e($submission['submitted_by_name']??'Nicht mehr verfügbar') ?></dd>
<?php if($submission['note']): ?><dt>Interne Notiz</dt><dd><?= nl2br(e($submission['note'])) ?></dd><?php endif; ?></dl>
<?php if(!empty($submissionConfirmation)): ?><div class="wc-actions uk-margin-bottom" data-tender-submission-confirmation><?= Ui::button('Versandbestätigung (PDF)',\App\Http\Controller\TenantTenderSubmissionConfirmationController::url((int)$tenant,(int)$id,$submissionConfirmation['type'],(int)$submissionConfirmation['source']),'secondary','file-pdf',['target'=>'_blank','rel'=>'noopener']) ?></div><?php endif; ?>
<?php if(isset($forms['withdraw_submission'])): ?><form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-submission-withdraw><?php $hidden($forms['withdraw_submission']); ?><label class="wc-field"><span class="wc-field__label">Begründung der Rücknahme</span><textarea class="wc-textarea" name="correction_reason" maxlength="1000" required></textarea><span class="wc-field__help">Die Abgabe bleibt im Verlauf erhalten. Der Status kehrt zur internen Freigabe zurück und eine neue Abgabe kann dokumentiert werden.</span></label><button class="wc-button wc-button--secondary" type="submit">Abgabe zurücknehmen</button></form><?php endif; ?>
</div></div>
<?php endif; ?>
