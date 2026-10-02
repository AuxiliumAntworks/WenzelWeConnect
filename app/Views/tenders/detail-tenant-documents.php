<?php use App\Services\TenderDocumentService; ?>
<div class="uk-grid-small" uk-grid><div class="uk-width-2-3@m"><div id="tender-documents" class="uk-card uk-card-default uk-card-body w-card"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Dokumente</h2><p class="w-card-subtitle">Nach Bereichen gegliederte Dokumente der Ausschreibung.</p></div><div><span class="uk-label"><?= count($documents) ?> Dokument(e)</span></div></div>
<?php if(!$canDocuments): ?><p class="uk-alert-warning">Kein Dokumentrecht für diese Ausschreibung.</p><?php else: ?>
<div class="w-tender-doc-groups">
<?php foreach($documentsByGroup as $groupCode=>$groupDocuments): ?>
<details class="w-tender-doc-area<?= $groupCode==='final'?' w-tender-doc-area--final':'' ?>" open><summary class="w-tender-doc-area-head"><div class="w-tender-doc-area-title"><span class="w-tender-doc-area-toggle" uk-icon="chevron-down"></span><h3><?= e(TenderDocumentService::documentGroupLabel($groupCode)) ?></h3></div><div class="w-tender-doc-area-actions"><span class="w-tender-doc-area-count"><?= count($groupDocuments) ?></span>
<?php if($groupDocuments): ?><a class="uk-button uk-button-default uk-button-small" href="<?= e($detailUrl('document-group-download',['group'=>$groupCode])) ?>" onclick="event.stopPropagation()"><span uk-icon="download"></span> Alle Dokumente herunterladen</a><?php else: ?><button class="uk-button uk-button-default uk-button-small" type="button" disabled><span uk-icon="download"></span> Alle Dokumente herunterladen</button><?php endif; ?>
</div></summary><div class="w-tender-doc-area-list">
<?php if(!$groupDocuments): ?><div class="w-tender-doc-area-empty">Keine Dokumente in diesem Bereich.</div><?php endif; ?>
<?php foreach($groupDocuments as $document): ?>
<div class="w-dashboard-list-item"><div class="w-dashboard-list-main"><strong><?= e($document['original_name']) ?></strong><div class="w-small w-muted"><?= e(date('d.m.Y H:i',strtotime($document['created_at']))) ?> · <?= e(number_format($document['size_bytes']/1024,1,',','.')) ?> KB · V<?= (int)$document['version_no'] ?><?= $document['successor_id']?' · Vorversion':'' ?></div><?php $documentNote=trim((string)($document['note']??'')); if($documentNote!==''&&!str_starts_with($documentNote,'Antwortdokument aus')): ?><div class="w-small"><?= e($documentNote) ?></div><?php endif; ?></div><div class="w-dashboard-list-actions"><a class="uk-button uk-button-default uk-button-small" href="<?= e($detailUrl('document-download',['document_id'=>$document['id']])) ?>"><span uk-icon="download"></span> Download</a></div></div>
<?php endforeach; ?></div></details>
<?php endforeach; ?></div><?php endif; ?></div></div>
<div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Dokument hochladen</h2>
<?php if($canUploadDocuments??false): ?>
<form method="post" action="<?= e($detailUrl('document-upload')) ?>" enctype="multipart/form-data" data-tender-document-upload>
<?= csrf_field() ?><?php foreach($documentUploadFields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<input type="hidden" name="tender_id" value="<?= (int)$id ?>">
<label for="tenderDocumentGroup">Bereich</label><?= \App\Admin\Ui::dropdown('document_group',TenderDocumentService::documentGroups(),'original','tenderDocumentGroup') ?>
<label class="uk-margin-small-top uk-display-block" for="tenderDocumentFiles">Dokumente</label><?= \App\Admin\Ui::filePicker('tender_files[]','tenderDocumentFiles',true) ?>
<label class="uk-margin-small-top">Notiz</label><input class="uk-input" name="note">
<button class="uk-button w-primary uk-width-1-1 uk-margin-small-top"><span uk-icon="upload"></span> Hochladen</button>
</form>
<?php elseif($canDocuments): ?><p class="w-muted">Hochladen ist mit den aktuellen Rechten oder in diesem Ausschreibungsstatus nicht verfügbar.</p><?php else: ?><p class="w-muted">Kein Dokumentrecht für diese Ausschreibung.</p><?php endif; ?>
<?php if($canDocuments): ?><a class="uk-button uk-button-default uk-width-1-1 uk-margin-small-top" href="<?= e($detailUrl('documents')) ?>">Dokumente</a><?php endif; ?>
</div></div></div>

<script src="/assets/admin/tender-document-upload.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tender-document-upload.js'),0,12)) ?>" defer></script>
