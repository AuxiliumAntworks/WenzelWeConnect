<?php
use App\Admin\Ui;
$backUrl='/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$id]);
page_back_action($backUrl,'Zur Ausschreibung');
page_start('Freigabe senden',(string)$row['title']);
$labels=['pending'=>'Offen','approved'=>'Freigegeben','rejected'=>'Abgelehnt','not_required'=>'Nicht mehr erforderlich'];
$hidden=static function(array $fields):void { echo csrf_field(); foreach($fields as $name=>$value)echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">'; };
?>
<link rel="stylesheet" href="/assets/admin/tender-approval.css?v=20260930-1">
<div class="w-actionbar" data-tender-approval-summary>
    <div><h2 class="w-card-title uk-margin-remove">Zur Freigabe senden</h2><p class="w-card-subtitle uk-margin-small-top"><?= e($customer['name']) ?> · <?= e($row['title']) ?></p></div>
</div>
<div class="wc-stack wc-stack--vertical">
<?php if($round): ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Interne Freigabe</h2></div></header><div class="wc-section__body">
<p data-approval-status><strong><?= e($labels[$round['status']]) ?></strong> · <?= $round['mode']==='any'?'1 von X – eine Zustimmung genügt':'X von X – alle ausgewählten Prüfer' ?></p>
<?php if($round['status']==='approved'): ?><?= Ui::button('Freigegebene Unterlagen herunterladen','/system/tenders/approval-package?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'round'=>(int)$round['id']]),'secondary') ?> <?= Ui::button('Einreichung per E-Mail','/system/tenders/delivery?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary','mail') ?> <?= Ui::button('Kundenlinks','/system/tenders/public-links?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary','link') ?><p><?= $resultRecord?'Das Ausschreibungsergebnis wurde dokumentiert. Abgabe, Ergebnis und freigegebener Stand bleiben gesperrt.':($submission?'Die externe Abgabe wurde dokumentiert. Der freigegebene Stand bleibt gesperrt.':'Intern freigegeben. Der geprüfte Stand bleibt gesperrt; die Ausschreibung wurde noch nicht eingereicht.') ?></p><?php elseif($round['status']==='pending'): ?><p>Der geprüfte Stand bleibt bis zur Entscheidung gesperrt.</p><?php else: ?><p>Die Ausschreibung kann überarbeitet und erneut zur Freigabe vorgelegt werden.</p><?php endif; ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Prüfer</th><th scope="col">Entscheidung</th><th scope="col">Begründung</th></tr></thead><tbody><?php foreach($round['decisions'] as $decision): ?><tr><td data-label="Prüfer"><?= e($decision['name']??'Benutzer') ?></td><td data-label="Entscheidung"><?= e($labels[$decision['status']]) ?></td><td data-label="Begründung"><?= e($decision['note']??'') ?></td></tr><?php endforeach; ?></tbody></table></div>
</div></section>
<?php endif; ?>
<?php if(isset($forms['request'])): ?>
<form method="post" class="uk-card uk-card-default uk-card-body w-card" data-tender-approval-request>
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
<?php if(isset($forms['approved'])||isset($forms['rejected'])): ?><section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Entscheidung</h2></div></header><div class="wc-section__body wc-form-grid">
<?php foreach(['approved'=>'Freigeben','rejected'=>'Ablehnen'] as $operation=>$label): if(!isset($forms[$operation]))continue; ?>
<form method="post" class="wc-stack wc-stack--vertical"><?php $hidden($forms[$operation]); ?><div class="wc-field"><label class="wc-field__label" for="note-<?= e($operation) ?>">Begründung <?= $operation==='rejected'?'(Pflichtfeld)':'(optional)' ?></label><textarea class="wc-textarea" id="note-<?= e($operation) ?>" name="note" maxlength="1000" <?= $operation==='rejected'?'required':'' ?>></textarea></div><button type="submit" class="wc-button wc-button--<?= $operation==='approved'?'primary':'secondary' ?>"><?= e($label) ?></button></form>
<?php endforeach; ?>
</div></section><?php endif; ?>
<?php if(isset($forms['submit'])): ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Abgabe dokumentieren</h3></div></header><div class="wc-section__body">
<p>Dieses Formular protokolliert eine bereits außerhalb von WeConnect erfolgte Einreichung. Es versendet keine Dateien und überträgt nichts an ein Portal.</p>
<form method="post" class="wc-stack wc-stack--vertical" data-tender-submission><?php $hidden($forms['submit']); ?>
<label class="wc-field"><span class="wc-field__label">Abgabeweg</span><select class="wc-select" name="channel" required><option value="portal">Ausschreibungsportal</option><option value="email">E-Mail</option><option value="other">Sonstiger Weg</option></select></label>
<?= Ui::textField('destination','Portal, Empfänger oder Ziel','',['required'=>true,'maxlength'=>500]) ?>
<?= Ui::textField('external_reference','Externer Nachweis oder Referenz','',['required'=>true,'maxlength'=>500]) ?>
<label class="wc-field"><span class="wc-field__label">Tatsächlicher Abgabezeitpunkt</span><input class="wc-input" type="datetime-local" name="submitted_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></label>
<label class="wc-field"><span class="wc-field__label">Interne Notiz (optional)</span><textarea class="wc-textarea" name="submission_note" maxlength="2000"></textarea></label>
<button class="wc-button wc-button--primary" type="submit">Abgabe verbindlich dokumentieren</button></form></div></section>
<?php elseif($submission): ?>
<section class="wc-section" data-tender-submission-record><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Dokumentierte Abgabe</h3></div></header><div class="wc-section__body"><dl>
<dt>Abgabeweg</dt><dd><?= e(['portal'=>'Ausschreibungsportal','email'=>'E-Mail','other'=>'Sonstiger Weg'][$submission['channel']]??$submission['channel']) ?></dd>
<dt>Ziel</dt><dd><?= e($submission['destination']) ?></dd><dt>Externer Nachweis</dt><dd><?= e($submission['external_reference']) ?></dd>
<dt>Abgegeben am</dt><dd><?= e(date('d.m.Y H:i',strtotime($submission['submitted_at']))) ?></dd><dt>Dokumentiert von</dt><dd><?= e($submission['submitted_by_name']??'Nicht mehr verfügbar') ?></dd>
<?php if($submission['note']): ?><dt>Interne Notiz</dt><dd><?= nl2br(e($submission['note'])) ?></dd><?php endif; ?></dl>
<?php if(isset($forms['withdraw_submission'])): ?><form method="post" class="wc-stack wc-stack--vertical" data-tender-submission-withdraw><?php $hidden($forms['withdraw_submission']); ?><label class="wc-field"><span class="wc-field__label">Begründung der Rücknahme</span><textarea class="wc-textarea" name="correction_reason" maxlength="1000" required></textarea><span class="wc-field__help">Die Abgabe bleibt im Verlauf erhalten. Der Status kehrt zur internen Freigabe zurück und eine neue Abgabe kann dokumentiert werden.</span></label><button class="wc-button wc-button--secondary" type="submit">Abgabe zurücknehmen</button></form><?php endif; ?>
</div></section>
<?php endif; ?>
<?php if(isset($forms['result'])): ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Ausschreibungsergebnis dokumentieren</h3></div></header><div class="wc-section__body">
<p>Erfassen Sie hier die tatsächlich erhaltene Zuschlagsentscheidung. Der Abschluss ändert den Status verbindlich auf „Gewonnen“ oder „Verloren“.</p>
<form method="post" class="wc-stack wc-stack--vertical" data-tender-result><?php $hidden($forms['result']); ?>
<label class="wc-field"><span class="wc-field__label">Ergebnis</span><select class="wc-select" name="result_outcome" required><option value="">Bitte auswählen</option><option value="won">Gewonnen</option><option value="lost">Verloren</option></select></label>
<?= Ui::textField('result_reference','Externer Nachweis oder Referenz','',['required'=>true,'maxlength'=>500]) ?>
<label class="wc-field"><span class="wc-field__label">Entscheidungszeitpunkt</span><input class="wc-input" type="datetime-local" name="decided_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></label>
<label class="wc-field"><span class="wc-field__label">Begründung (bei „Verloren“ erforderlich)</span><textarea class="wc-textarea" name="result_reason" maxlength="1000"></textarea></label>
<label class="wc-field"><span class="wc-field__label">Interne Notiz (optional)</span><textarea class="wc-textarea" name="result_note" maxlength="2000"></textarea></label>
<button class="wc-button wc-button--primary" type="submit">Ergebnis verbindlich dokumentieren</button></form></div></section>
<?php elseif($resultRecord): ?>
<section class="wc-section" data-tender-result-record><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Dokumentiertes Ausschreibungsergebnis</h3></div></header><div class="wc-section__body"><dl>
<dt>Ergebnis</dt><dd><?= $resultRecord['outcome']==='won'?'Gewonnen':'Verloren' ?></dd><dt>Externer Nachweis</dt><dd><?= e($resultRecord['external_reference']) ?></dd>
<dt>Entschieden am</dt><dd><?= e(date('d.m.Y H:i',strtotime($resultRecord['decided_at']))) ?></dd><dt>Dokumentiert von</dt><dd><?= e($resultRecord['recorded_by_name']??'Nicht mehr verfügbar') ?></dd>
<?php if($resultRecord['reason']): ?><dt>Begründung</dt><dd><?= nl2br(e($resultRecord['reason'])) ?></dd><?php endif; ?><?php if($resultRecord['note']): ?><dt>Interne Notiz</dt><dd><?= nl2br(e($resultRecord['note'])) ?></dd><?php endif; ?></dl>
<?php if(isset($forms['withdraw_result'])): ?><form method="post" class="wc-stack wc-stack--vertical" data-tender-result-withdraw><?php $hidden($forms['withdraw_result']); ?><label class="wc-field"><span class="wc-field__label">Begründung der Rücknahme</span><textarea class="wc-textarea" name="correction_reason" maxlength="1000" required></textarea><span class="wc-field__help">Das Ergebnis bleibt im Verlauf erhalten. Der Status kehrt zu „Abgegeben“ zurück und ein korrigiertes Ergebnis kann dokumentiert werden.</span></label><button class="wc-button wc-button--secondary" type="submit">Ergebnis zurücknehmen</button></form><?php endif; ?>
</div></section>
<?php endif; ?>
<?php $withdrawnResults=array_values(array_filter($correctionHistory['results'],static fn(array $entry):bool=>!empty($entry['withdrawn_at'])));$withdrawnSubmissions=array_values(array_filter($correctionHistory['submissions'],static fn(array $entry):bool=>!empty($entry['withdrawn_at']))); ?>
<?php if($withdrawnResults||$withdrawnSubmissions): ?><section class="wc-section" data-tender-correction-history><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Korrekturverlauf</h3></div></header><div class="wc-section__body">
<?php foreach($withdrawnResults as $entry): ?><article><strong>Ergebnis <?= $entry['outcome']==='won'?'„Gewonnen“':'„Verloren“' ?> zurückgenommen</strong><p><?= nl2br(e($entry['withdrawal_reason'])) ?></p><p><?= e($entry['withdrawn_by_name']??'Nicht mehr verfügbar') ?> · <?= e(date('d.m.Y H:i',strtotime($entry['withdrawn_at']))) ?></p></article><?php endforeach; ?>
<?php foreach($withdrawnSubmissions as $entry): ?><article><strong>Abgabe zurückgenommen</strong><p><?= e($entry['external_reference']) ?> · <?= e(date('d.m.Y H:i',strtotime($entry['submitted_at']))) ?></p><p><?= nl2br(e($entry['withdrawal_reason'])) ?></p><p><?= e($entry['withdrawn_by_name']??'Nicht mehr verfügbar') ?> · <?= e(date('d.m.Y H:i',strtotime($entry['withdrawn_at']))) ?></p></article><?php endforeach; ?>
</div></section><?php endif; ?>
<?php if(isset($forms['archive'])||$archives): ?><section class="wc-section" data-tender-archives><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Abschlussarchiv</h3></div></header><div class="wc-section__body">
<p>Das Abschlussarchiv hält den freigegebenen Dokumentstand, Freigabe, Abgabe, Ergebnis und den bisherigen Korrekturverlauf gemeinsam und unveränderlich fest.</p>
<?php if(isset($forms['archive'])): ?><form method="post" data-tender-archive-create><?php $hidden($forms['archive']); ?><button class="wc-button wc-button--primary" type="submit">Abschlussarchiv erstellen</button></form><?php endif; ?>
<?php foreach($archives as $archive): ?><article data-tender-archive>
<p><strong><?= $archive['outcome']==='won'?'Gewonnen':'Verloren' ?></strong> · Ergebnis #<?= (int)$archive['result_id'] ?> · <?= empty($archive['withdrawn_at'])?'Aktueller Abschluss':'Durch spätere Korrektur ersetzt' ?></p>
<p>Erstellt von <?= e($archive['created_by_name']??'Nicht mehr verfügbar') ?> am <?= e(date('d.m.Y H:i',strtotime($archive['created_at']))) ?> · <?= e(number_format((int)$archive['size_bytes']/1024,1,',','.')) ?> KiB</p>
<p><small class="wc-integrity-hash">SHA-256: <?= e($archive['sha256']) ?></small></p>
<?= Ui::button('Abschlussarchiv herunterladen','/system/tenders/archive-download?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'archive'=>(int)$archive['id']]),'secondary') ?>
</article><?php endforeach; ?>
</div></section><?php endif; ?>
    <div class="w-actions">
        <?php if(isset($forms['request'])): ?><?= Ui::button('Freigabevorprüfung','/system/tenders/approval-check?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?><?php endif; ?>
        <?= Ui::button('Meine Freigaben','/system/tenders/approvals?'.http_build_query(['tenant'=>$tenant]),'secondary') ?>
        <?= Ui::button('Dokumente ansehen','/system/tenders/documents?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?>
    </div>
<?php require __DIR__.'/tender-approval-history.php'; ?>
</div>
<script src="/assets/admin/tender-approval.js?v=20260930-1" defer></script>
<?php page_end(); ?>
