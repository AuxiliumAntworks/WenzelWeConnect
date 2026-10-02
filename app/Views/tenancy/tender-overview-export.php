<?php
use App\Admin\Ui;
use App\Services\TenderDocumentService;
page_back_action('/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'tab'=>'overview']),'Zur Ausschreibung');
page_start($send?'Ausschreibung intern senden':'Ausschreibung als PDF',(string)$report['tender']['title'],false,(string)$report['tender']['customer_name']);
$hidden=static function(array $values):void{echo csrf_field();foreach($values as $name=>$value)echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';};
$groups=TenderDocumentService::documentGroups();
$asset=static fn(string $path):string=>$path.'?v='.substr(hash_file('sha256',dirname(__DIR__,3).'/public'.$path),0,12);
$labels=['sending'=>'Übertragung läuft','sent'=>'Versendet','uncertain'=>'Ausgang ungeklärt','failed'=>'Nicht versendet'];
?>
<link rel="stylesheet" href="<?= e($asset('/assets/admin/tender-overview.css')) ?>">
<?php if($error!==''): ?><?= Ui::alert($error,'danger') ?><?php endif; ?>
<?php if(isset($_GET['result'])): ?><?= Ui::alert(($_GET['result']==='sent'?'Die Ausschreibungsübersicht wurde intern versendet.':'Der Versand ist noch nicht bestätigt. Bitte den Versandverlauf prüfen.'),$_GET['result']==='sent'?'success':'warning') ?><?php endif; ?>
<?php if(!$ready): ?><?= Ui::alert('Interner Versand ist noch nicht eingerichtet.','warning') ?><?php endif; ?>
<?php if($unresolved): ?><?= Ui::alert('Vor einem weiteren Versand den ungeklärten Versandversuch im Verlauf prüfen.','warning') ?><?php endif; ?>
<form method="post" class="wc-stack wc-stack--vertical wc-tender-overview-form" data-tender-overview-form>
<?php $hidden($fields); ?>
<?php if($send): ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Interne Nachricht</h2></header><div class="wc-section__body">
<div class="wc-form-grid wc-form-grid--pickers">
<div data-overview-recipients="<?= e(json_encode($recipients,JSON_THROW_ON_ERROR)) ?>" data-overview-selected="<?= e(json_encode($selectedRecipients)) ?>">
<label class="wc-field__label" for="overview-recipient">Empfänger</label><input class="wc-input" type="search" id="overview-recipient" placeholder="Name oder E-Mail suchen"><input type="hidden" data-overview-value><div data-overview-selection></div>
</div>
<div><?= Ui::textField('subject','Betreff',$subject,['required'=>true,'maxlength'=>255]) ?></div>
</div>
<?php if(!$recipients): ?><p>Keine internen Empfänger mit Dokumentleserecht verfügbar.</p><?php endif; ?>
<div class="wc-field uk-margin-top"><label class="wc-field__label" for="overview-message">Nachricht</label><textarea id="overview-message" class="wc-textarea w-mail-editor-textarea js-mail-rich-editor" name="body" rows="8" maxlength="100000" data-editorjs="on" data-editor-type="mail"<?= \App\Services\EditorVariableCatalogService::attributes(\App\Services\TenderOverviewMessage::variables()) ?>><?= e($body) ?></textarea></div>
</div></section>
<?php endif; ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Dokumente</h2></header><div class="wc-section__body">
<p>Ausgewählte PDFs werden als Seiten angehängt. Alle Dokumente bleiben in der Übersicht aufgelistet.</p>
<?php if(!$report['documents']): ?><p>Keine Dokumente vorhanden.</p><?php else: ?>
<div class="wc-stack wc-stack--vertical wc-tender-overview-documents">
<?php foreach($report['documents'] as $document): $label=$document['original_name'].' · '.($groups[$document['document_group']]??$document['document_group']).' · Version '.$document['version_no'].(!empty($document['successor_id'])?' · Durch neuere Version ersetzt':''); ?>
<?php if(($document['mime_type']??'')==='application/pdf'): ?>
<div class="uk-text-break"><?= Ui::checkbox('document_ids[]',$label,in_array((int)$document['id'],$selected,true),(string)$document['id'],'',['id'=>'overview-document-'.$document['id']]) ?></div>
<?php else: ?><div class="uk-text-break"><?= e($label) ?> <?= Ui::badge('Nur aufgelistet','neutral') ?></div><?php endif; ?>
<?php endforeach; ?></div><?php endif; ?>
</div></section>
<div class="wc-button-row">
<?= Ui::button($send?'Intern senden':'PDF erstellen','','primary',$send?'mail':'file-pdf',['type'=>'submit','disabled'=>!$ready||$unresolved||($send&&!$recipients)]) ?>
</div></form>
<?php if($send&&$history): ?>
<section class="wc-section uk-margin-top"><header class="wc-section__header"><h2 class="wc-section__title">Interner Versandverlauf</h2></header><div class="wc-section__body">
<?php foreach($history as $attempt): ?>
<article class="uk-margin-bottom uk-text-break"><p><strong><?= e($labels[$attempt['status']]??$attempt['status']) ?></strong> · <?= e($attempt['created_at']) ?><br><span class="uk-text-break"><?= e($attempt['recipients']) ?></span><br><?= e($attempt['subject']) ?> · <?= e($attempt['actor_name']) ?></p>
<?php if($attempt['resolution_reason']): ?><p><?= e($attempt['resolution_reason']) ?></p><?php endif; ?>
<?php if(isset($resolutionFields[$attempt['id']])): ?><form method="post"><?php $hidden($resolutionFields[$attempt['id']]); ?>
<div class="wc-form-grid"><label class="wc-field"><span class="wc-field__label">Versandergebnis</span><select class="wc-select" name="resolution" required><option value="">Bitte auswählen</option><option value="sent">Versand bestätigt</option><option value="failed">Nicht versendet</option></select></label>
<label class="wc-field"><span class="wc-field__label">Begründung der Klärung</span><input class="wc-input" name="reason" required maxlength="1000"></label></div>
<div class="wc-button-row uk-margin-top"><?= Ui::button('Ergebnis bestätigen','','secondary','check',['type'=>'submit']) ?></div></form><?php endif; ?>
</article><?php endforeach; ?></div></section><?php endif; ?>
<?php if($send): ?>
<link rel="stylesheet" href="<?= e($asset('/assets/admin/company-picker.css')) ?>">
<script src="<?= e($asset('/assets/admin/company-picker.js')) ?>" defer></script>
<script src="<?= e($asset('/assets/admin/tender-overview.js')) ?>" defer></script>
<?php endif; ?>
<?php page_end(); ?>
