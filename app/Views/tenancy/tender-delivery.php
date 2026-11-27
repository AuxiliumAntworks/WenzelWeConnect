<?php use App\Admin\Ui; if(empty($embedded))page_start('Einreichung per E-Mail','Ausschreibungen');
$hidden=static function(array $fields):void {echo csrf_field();foreach($fields as $name=>$value)echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';};
$labels=['sending'=>'Übertragung läuft','sent'=>'Versendet','uncertain'=>'Ausgang ungeklärt','failed'=>'Nicht versendet'];
?>
<?php if(isset($originalsAvailable)&&!$originalsAvailable): ?><?= Ui::alert(\App\Tenancy\TenantTenderRequests::ORIGINALS_REQUIRED,'warning') ?><?php endif; ?>

<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title"><?= e(!empty($embedded)?'Einreichung per E-Mail':$row['title']) ?></h2><?php if(empty($embedded)): ?><?= Ui::button('Zur Freigabe','/system/tenders/approval-workflow?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?><?php endif; ?></header><div class="wc-section__body">
<?php if(empty($embedded))require __DIR__.'/tender-result-text-summary.php'; ?>
<p>Versendet werden die ausgewählten Ergebnisdokumente über die Maileinstellungen des aktiven Mandanten.</p>
<?php if(isset($_GET['result'])): ?><?= Ui::alert(match((string)$_GET['result']){'sent'=>'Der Versand wurde bestätigt und als Abgabe dokumentiert.','failed'=>'Der Versandversuch wurde als nicht versendet geklärt.','uncertain','sending'=>'Der Ausgang des Versandversuchs ist ungeklärt. Vor einem neuen Versuch muss er geprüft werden.',default=>'Der Vorgang wurde verarbeitet.'},in_array((string)$_GET['result'],['sent','failed'],true)?'success':'warning') ?><?php endif; ?>
<?php if(isset($forms['send'])): ?><section class="wc-section"><header class="wc-section__header"><h3 class="wc-section__title">Ergebnisdokumente einreichen</h3></header><div class="wc-section__body">
<form method="post" action="/system/tenders/delivery?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant,'guide'=>!empty($embedded)?7:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-delivery><?php $hidden($forms['send']); ?>
<?php if(!empty($embedded)): ?><div class="wc-form-grid wc-form-grid--pickers"><div><?php endif; ?>
<div class="wc-field" data-approval-field="recipient_contact_id" data-approval-max="1" data-approval-people="<?= e(json_encode($recipients,JSON_THROW_ON_ERROR)) ?>"><label class="wc-field__label" for="tender-delivery-recipient">Kundenansprechpartner</label><input id="tender-delivery-recipient" class="wc-input" type="search" placeholder="Name oder E-Mail suchen"><input type="hidden" data-approval-selected><div data-approval-selection class="wc-stack wc-stack--vertical"></div></div>
<?php if(!empty($embedded)): ?></div><div><?php endif; ?>
<?= Ui::textField('subject','Betreff',$mailDefaults['subject']??('Ausschreibung: '.$row['title']),['required'=>true,'maxlength'=>255]) ?>
<?php if(!empty($embedded)): ?></div></div><?php endif; ?>
<?php if(!$recipients): ?><p>Beim gewählten Unternehmen ist kein aktiver Ansprechpartner mit gültiger E-Mail-Adresse vorhanden.</p><?php endif; ?>
<div class="wc-field"><label class="wc-field__label" for="tender-delivery-body">Nachricht</label><textarea id="tender-delivery-body" class="wc-textarea w-mail-editor-textarea js-mail-rich-editor" name="body" rows="8" maxlength="100000" data-editorjs="on" data-editor-type="mail"<?= \App\Services\EditorVariableCatalogService::attributes('tender-submission') ?>><?= e($mailDefaults['body']??'') ?></textarea></div>
<?php if(isset($deliveryDocuments)): ?><div class="wc-field" role="group" aria-labelledby="tender-delivery-files-label" aria-describedby="tender-delivery-files-help">
<input type="hidden" name="document_selection_present" value="1">
<span class="wc-field__label" id="tender-delivery-files-label">Dateien für den Versand</span>
<p class="wc-field__help" id="tender-delivery-files-help">Wählen Sie die Dateien für die Downloadseite. Die Dateien werden nicht an die E-Mail angehängt. Wenn Sie keine Datei auswählen, wird nur die Nachricht ohne Anhang und ohne Downloadlink versendet.</p>
<div class="wc-form-grid">
<?php foreach($deliveryDocuments??[] as $document): ?>
<label class="wc-check"><input class="wc-check__control" type="checkbox" name="document_ids[]" value="<?= (int)$document['id'] ?>"><span class="wc-check__text"><span><?= e($document['original_name']) ?></span><small>Version <?= (int)$document['version_no'] ?></small></span></label>
<?php endforeach; ?>
</div></div><?php endif; ?>
<p class="wc-field__help"><?= $submission?'Der erneute Versand bleibt mit dem bestehenden Abgabenachweis verknüpft.':'Ein bestätigter Transport erzeugt automatisch den Abgabenachweis und setzt den Status auf „Abgegeben“.' ?> Bei unklarem Ausgang erfolgt keine automatische Wiederholung.</p>
<div class="wc-actions"><button class="wc-button wc-button--secondary" type="button" data-tender-mail-preview-open data-preview-url="/system/tenders/delivery/preview?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant])) ?>" aria-controls="tender-mail-preview" aria-haspopup="dialog"><span aria-hidden="true" uk-icon="eye"></span> Mail-Vorschau</button><button class="wc-button wc-button--primary" type="submit" <?= !$recipients?'disabled':'' ?>>Ergebnisdokumente senden</button></div></form></div></section>
<div id="tender-mail-preview" class="uk-flex-top" uk-modal data-tender-mail-preview><div class="uk-modal-dialog uk-modal-body uk-margin-auto-vertical wc-stack wc-stack--vertical" style="width:820px;max-width:100%;border-radius:18px"><button class="uk-modal-close-default" type="button" uk-close aria-label="Schließen"></button><h2 class="uk-modal-title">Mail-Vorschau</h2>
<p class="wc-field__help">Vorschau der E-Mail mit aufgelösten Variablen. Es wird nichts gespeichert und nichts versendet.</p>
<div data-tender-mail-preview-status aria-live="polite"></div>
<div class="wc-form-grid" data-tender-mail-preview-meta hidden><div class="wc-field"><span class="wc-field__label">Empfänger</span><span class="wc-field__value" data-tender-mail-preview-recipient></span></div><div class="wc-field"><span class="wc-field__label">Betreff</span><span class="wc-field__value" data-tender-mail-preview-subject></span></div></div>
<iframe title="Mail-Vorschau" sandbox="" data-tender-mail-preview-frame hidden style="width:100%;height:60vh;min-height:360px;border:1px solid #e5e7eb;border-radius:12px;background:#fff"></iframe>
<div class="wc-actions"><button class="wc-button wc-button--secondary uk-modal-close" type="button">Schließen</button></div>
</div></div><script src="/assets/admin/tender-mail-preview.js?v=<?= e(substr((string)hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tender-mail-preview.js'),0,16)) ?>" defer></script><?php endif; ?>
<?php if($submission&&!isset($forms['send'])): ?><p>Für diese Ausschreibung besteht bereits ein aktiver Abgabenachweis. Ein weiterer Versand ist nach Widerruf des zugehörigen Kundenlinks oder einer begründeten Rücknahme der Abgabe möglich.</p><?php endif; ?>
<?php if($deliveries): ?><section class="wc-section" data-tender-delivery-history><header class="wc-section__header"><h3 class="wc-section__title">Versandverlauf</h3></header><div class="wc-section__body">
<?php foreach($deliveries as $delivery): ?><article data-tender-delivery-attempt><p><strong><?= e($labels[$delivery['status']]??$delivery['status']) ?></strong> · <?= e($delivery['recipient']) ?> · <?= e(date('d.m.Y H:i',strtotime($delivery['created_at']))) ?></p><p><?= e($delivery['subject']) ?> · <?= e($delivery['actor_name']??'Nicht mehr verfügbar') ?><?= !empty($delivery['withdrawn_at'])?' · Abgabe später zurückgenommen':'' ?></p>
<?php if($delivery['reconciliation']): ?><p>Geklärt von <?= e($delivery['reconciled_by_name']??'Nicht mehr verfügbar') ?>: <?= nl2br(e($delivery['reconciliation_reason'])) ?></p><?php endif; ?>
<?php foreach($forms['reconcile'][(int)$delivery['id']]??[] as $operation=>$fields): ?><form method="post" action="/system/tenders/delivery?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant,'guide'=>!empty($embedded)?7:0])) ?>" class="wc-stack wc-stack--vertical" data-tender-delivery-reconcile><?php $hidden($fields); ?><label class="wc-field"><span class="wc-field__label">Begründung der Klärung</span><textarea class="wc-textarea" name="reconciliation_reason" maxlength="1000" required></textarea></label><button class="wc-button wc-button--secondary" type="submit"><?= $operation==='confirmed_sent'?'Als versendet bestätigen':'Als nicht versendet bestätigen' ?></button></form><?php endforeach; ?>
</article><?php endforeach; ?></div></section><?php endif; ?>
</div></section><script src="/assets/admin/tenant-offer-approval.js" defer></script><?php if(empty($embedded))page_end(); ?>
